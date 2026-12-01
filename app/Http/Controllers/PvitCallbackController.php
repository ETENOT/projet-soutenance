<?php

namespace App\Http\Controllers;

use App\Models\PvitTransaction;
use App\Services\PvitTransactionService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Throwable;

// Notification PVit : non signée, donc on redemande toujours le statut à PVit
class PvitCallbackController extends Controller
{
    public function __invoke(Request $request, PvitTransactionService $service): JsonResponse
    {
        $payload = $request->all();
        $transactionId = $payload['transactionId'] ?? null;
        $reference = $payload['merchantReferenceId'] ?? null;
        $code = $payload['code'] ?? null;
        $reference = is_string($reference) ? $reference : null;

        Log::info('PVit callback received.', ['reference' => $reference]);

        $transaction = $reference
            ? PvitTransaction::where('reference', $reference)->first()
            : null;

        if (! $transaction) {
            Log::warning('PVit callback references an unknown transaction.', ['reference' => $reference]);
        } elseif ($transaction->status === PvitTransaction::PENDING) {
            $transaction->update([
                'pvit_transaction_id' => is_scalar($transactionId)
                    ? (string) $transactionId
                    : $transaction->pvit_transaction_id,
                'callback_payload' => $payload,
                'callback_received_at' => now(),
            ]);

            try {
                $service->synchroniser($transaction);
            } catch (Throwable $e) {
                report($e);
            }
        }

        // Accusé attendu par PVit : le transactionId et le code reçus
        return response()->json([
            'transactionId' => $transactionId,
            'responseCode' => $code,
        ], 200);
    }
}