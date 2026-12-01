<?php

namespace App\Services;

use App\Models\Inscription;
use App\Models\PvitTransaction;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use InvalidArgumentException;
use RuntimeException;

class PvitPaymentService
{
    // Les informations indispensables à un paiement sont-elles dans le .env ?
    public function estConfigure(): bool
    {
        foreach (['base_url', 'code_url_secret', 'code_url_payment', 'code_url_status',
            'account_code', 'secret_password', 'callback_url_code'] as $cle) {
            if (trim((string) config('pvit.' . $cle)) === '') {
                return false;
            }
        }

        return true;
    }

    // Numéro saisi -> format local (074123456), ou null s'il n'est pas pris en charge
    public function normaliserNumero(?string $saisie): ?string
    {
        $chiffres = preg_replace('/\D+/', '', (string) $saisie);

        if (str_starts_with($chiffres, '00')) {
            $chiffres = substr($chiffres, 2);
        }

        if (str_starts_with($chiffres, '241') && strlen($chiffres) >= 11) {
            $chiffres = substr($chiffres, 3);
        }

        if (strlen($chiffres) === 8) {
            $chiffres = '0' . $chiffres;
        }

        // Airtel : 074, 076, 077 / Moov : 060, 062, 065, 066
        return preg_match('/^0(7[467]|6[0256])\d{6}$/', $chiffres) ? $chiffres : null;
    }

    // L'opérateur se déduit du début du numéro (06 = Moov, sinon Airtel)
    public function operateurDuNumero(string $numero): string
    {
        return str_starts_with($numero, '06') ? 'MOOV_MONEY' : 'AIRTEL_MONEY';
    }

    public function createPayment(
        mixed $amount,
        string $customerPhone,
        string $operator,
        string $freeInfo,
        string $product,
        ?Inscription $inscription = null,
        ?int $paymentAmount = null
    ): PvitTransaction {
        if (! is_int($amount) && (! is_string($amount) || ! ctype_digit($amount))) {
            throw new InvalidArgumentException('Payment amount must be a positive integer.');
        }

        $validatedAmount = filter_var(
            $amount,
            FILTER_VALIDATE_INT,
            ['options' => ['min_range' => 1]]
        );

        if ($validatedAmount === false) {
            throw new InvalidArgumentException('Payment amount must be a positive integer.');
        }

        if ($customerPhone === '' || ! ctype_digit($customerPhone)) {
            throw new InvalidArgumentException('Customer phone must contain digits only.');
        }

        $operatorCodes = config('pvit.operator_codes', []);

        if (
            ! is_array($operatorCodes)
            || ! isset($operatorCodes[$operator])
            || ! is_string($operatorCodes[$operator])
            || $operatorCodes[$operator] === ''
        ) {
            throw new InvalidArgumentException('Unsupported PVit operator.');
        }

        $baseUrl = trim((string) config('pvit.base_url'));
        $paymentCode = trim((string) config('pvit.code_url_payment'));
        $accountCode = trim((string) config('pvit.account_code'));
        $callbackUrlCode = trim((string) config('pvit.callback_url_code'));

        if ($baseUrl === '' || $paymentCode === '' || $accountCode === '' || $callbackUrlCode === '') {
            throw new RuntimeException('PVit payment is not fully configured.');
        }

        $secret = app(PvitAuthService::class)->getSecret();

        $referenceAttempts = 0;

        while (true) {
            $reference = 'PV'.now()->format('ymdHis').Str::upper(Str::random(4));

            try {
                $transaction = PvitTransaction::create([
                    'reference' => $reference,
                    'inscription_id' => $inscription?->id,
                    // Montant à enregistrer sur le paiement (peut différer du montant de test envoyé)
                    'payment_amount' => $paymentAmount ?? $validatedAmount,
                    'operator' => $operator,
                    'amount' => $validatedAmount,
                    'customer_phone' => $customerPhone,
                    'status' => PvitTransaction::PENDING,
                ]);

                break;
            } catch (UniqueConstraintViolationException $exception) {
                $referenceAttempts++;

                if ($referenceAttempts >= 3) {
                    throw $exception;
                }
            }
        }

        $url = rtrim($baseUrl, '/')
            .'/v2/'.trim($paymentCode, '/')
            .'/rest';

        $payload = [
            'agent' => 'AGENT-1',
            'amount' => $validatedAmount,
            'callback_url_code' => $callbackUrlCode,
            'customer_account_number' => $customerPhone,
            'merchant_operation_account_code' => $accountCode,
            'transaction_type' => 'PAYMENT',
            'owner_charge' => 'CUSTOMER',
            'owner_charge_operator' => 'CUSTOMER',
            'free_info' => $freeInfo,
            'product' => $product,
            'operator_code' => $operatorCodes[$operator],
            'reference' => $transaction->reference,
            'service' => 'RESTFUL',
        ];

        try {
            $response = Http::withHeaders([
                'X-Secret' => $secret,
                'Accept' => 'application/json',
                'Content-Type' => 'application/json',
                'X-Callback-MediaType' => 'application/json',
            ])->timeout(30)->post($url, $payload);
        } catch (ConnectionException) {
            // Réponse inconnue : PVit a peut-être reçu la demande, la transaction reste PENDING
            Log::warning('PVit payment request failed due to a connection error.', [
                'reference' => $transaction->reference,
            ]);

            throw new RuntimeException('PVit payment request could not be completed.');
        }

        if (! $response->successful()) {
            // Seul un refus clair (4xx) est un échec ; une erreur serveur (5xx) reste incertaine
            if ($response->clientError()) {
                $transaction->update(['status' => PvitTransaction::FAILED]);
            }

            // Clé refusée : on en redemandera une au prochain essai
            if (in_array($response->status(), [401, 403], true)) {
                Cache::forget('pvit.auth.secret');
            }

            $responseBody = $this->sanitizeErrorResponse(
                $response->body(),
                $secret,
                (string) config('pvit.secret_password', '')
            );

            Log::channel('single')->error('PVit payment request failed.', [
                'http_status' => $response->status(),
                'response_body' => $responseBody,
            ]);

            throw new RuntimeException(
                'PVit payment request failed with HTTP status '.$response->status()
                .'. Response body: '.($responseBody !== '' ? $responseBody : '[empty response body]')
            );
        }

        // Demande acceptée : on garde l'identifiant PVit pour vérifier le statut ensuite
        $data = $response->json();
        $data = is_array($data) ? $data : [];
        $pvitId = $data['reference_id'] ?? $data['transaction_id'] ?? $data['transactionId'] ?? null;
        $message = is_string($data['message'] ?? null) ? $data['message'] : null;

        if (is_scalar($pvitId)) {
            $transaction->update(['pvit_transaction_id' => (string) $pvitId]);
        }

        // PVit peut refuser la demande avec une réponse HTTP 200
        if (strtoupper((string) ($data['status'] ?? '')) === PvitTransaction::FAILED) {
            $transaction->update(['status' => PvitTransaction::FAILED, 'message' => $message]);

            throw new RuntimeException('PVit refused the payment request. '.$message);
        }

        // Le paiement reste PENDING tant que l'API de statut ne l'a pas confirmé
        return $transaction;
    }

    private function sanitizeErrorResponse(string $body, string $secret, string $password): string
    {
        $sensitiveValues = array_values(array_filter(
            [$secret, $password],
            static fn (string $value): bool => $value !== ''
        ));
        $decoded = json_decode($body, true);

        if (json_last_error() === JSON_ERROR_NONE && is_array($decoded)) {
            $sanitized = $this->sanitizeResponseData($decoded, $sensitiveValues);
            $encoded = json_encode(
                $sanitized,
                JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE
            );

            if (is_string($encoded)) {
                $body = $encoded;
            }
        }

        if ($sensitiveValues !== []) {
            $body = str_replace($sensitiveValues, '[REDACTED]', $body);
        }

        $body = preg_replace(
            '~(?:X-Secret|PVIT_SECRET_PASSWORD|secret|password|authorization|cookie)\s*[:=]\s*(?:"[^"]*"|\'[^\']*\'|[^\s,;]+)~i',
            '[REDACTED]',
            $body
        ) ?? $body;

        return str_ireplace('X-Secret', '[REDACTED_HEADER]', $body);
    }

    private function sanitizeResponseData(mixed $data, array $sensitiveValues): mixed
    {
        if (! is_array($data)) {
            return is_string($data)
                ? $this->sanitizeErrorResponseText($data, $sensitiveValues)
                : $data;
        }

        $sanitized = [];

        foreach ($data as $key => $value) {
            if (is_string($key) && preg_match('/secret|password|authorization|cookie|header|credential|env/i', $key) === 1) {
                $sanitized['[REDACTED_FIELD]'] = '[REDACTED]';

                continue;
            }

            $sanitized[$key] = $this->sanitizeResponseData($value, $sensitiveValues);
        }

        return $sanitized;
    }

    private function sanitizeErrorResponseText(string $text, array $sensitiveValues): string
    {
        if ($sensitiveValues !== []) {
            $text = str_replace($sensitiveValues, '[REDACTED]', $text);
        }

        return str_ireplace('X-Secret', '[REDACTED_HEADER]', $text);
    }
}