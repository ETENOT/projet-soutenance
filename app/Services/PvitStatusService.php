<?php

namespace App\Services;

use App\Models\PvitTransaction;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

// API de statut PVit : la seule source de vérité sur l'issue d'un paiement
class PvitStatusService
{
    // Retourne null si PVit n'a pas pu répondre (on réessaiera plus tard)
    public function checkStatus(PvitTransaction $transaction): ?array
    {
        $baseUrl = trim((string) config('pvit.base_url'));
        $statusCode = trim((string) config('pvit.code_url_status'));
        $accountCode = trim((string) config('pvit.account_code'));

        if ($baseUrl === '' || $statusCode === '' || $accountCode === '') {
            Log::warning('PVit status check is not fully configured.');

            return null;
        }

        // Pas de « /v2 » sur cette API
        $url = rtrim($baseUrl, '/') . '/' . trim($statusCode, '/') . '/status';

        // Notre référence d'abord, puis l'identifiant PVit si elle n'est pas reconnue
        $identifiants = array_filter([$transaction->reference, $transaction->pvit_transaction_id]);

        foreach ($identifiants as $identifiant) {
            try {
                $response = Http::withHeaders(['X-Secret' => app(PvitAuthService::class)->getSecret()])
                    ->acceptJson()
                    ->timeout(20)
                    ->get($url, [
                        'transactionId' => $identifiant,
                        'accountOperationCode' => $accountCode,
                        'transactionOperation' => 'PAYMENT',
                    ]);
            } catch (Throwable $e) {
                Log::warning('PVit status check failed.', ['reference' => $transaction->reference, 'error' => $e->getMessage()]);

                return null;
            }

            if (in_array($response->status(), [401, 403], true)) {
                Cache::forget('pvit.auth.secret');
            }

            $data = $response->json();
            $status = is_array($data) ? strtoupper((string) ($data['status'] ?? '')) : '';

            // La réponse doit décrire une transaction, pas seulement une erreur
            $decritUneTransaction = is_array($data) && array_intersect(
                ['amount', 'transactionId', 'transaction_id', 'merchantReferenceId', 'reference_id'],
                array_keys($data)
            ) !== [];

            if ($response->successful() && $status !== '' && ($status === PvitTransaction::SUCCESS || $decritUneTransaction)) {
                return [
                    'status' => $status,
                    'amount' => is_numeric($data['amount'] ?? null) ? (float) $data['amount'] : null,
                    'message' => is_string($data['message'] ?? null) ? $data['message'] : null,
                ];
            }

            Log::warning('PVit status response not usable.', [
                'reference' => $transaction->reference,
                'http_status' => $response->status(),
                'response_body' => mb_substr($response->body(), 0, 500),
            ]);
        }

        return null;
    }
}