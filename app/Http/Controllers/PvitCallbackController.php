<?php

namespace App\Http\Controllers;

use App\Models\PvitTransaction;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class PvitCallbackController extends Controller
{
    public function __invoke(Request $request): JsonResponse
    {
        $payload = $request->json()->all();
        $transactionId = $payload['transactionId'] ?? null;
        $merchantReferenceId = $payload['merchantReferenceId'] ?? null;
        $status = $payload['status'] ?? null;
        $code = $payload['code'] ?? null;

        $logReference = is_string($merchantReferenceId) ? $merchantReferenceId : null;
        $logStatus = is_string($status) ? $status : null;

        Log::info('PVit callback received.', [
            'reference' => $logReference,
            'status' => $logStatus,
        ]);

        // TODO: Restrict requests to PVit's official IP addresses once PVit provides the list.
        // TODO: Confirm with PVit whether callback signature verification is available.

        if (! is_string($merchantReferenceId) || $merchantReferenceId === '') {
            Log::warning('PVit callback has no valid merchant reference.');

            return $this->acknowledge($transactionId, $code);
        }

        $result = DB::transaction(function () use (
            $merchantReferenceId,
            $transactionId,
            $status,
            $payload
        ): string {
            $transaction = PvitTransaction::query()
                ->where('reference', $merchantReferenceId)
                ->lockForUpdate()
                ->first();

            if (! $transaction) {
                return 'unknown';
            }

            if (in_array($transaction->status, [PvitTransaction::SUCCESS, PvitTransaction::FAILED], true)) {
                return 'already_final';
            }

            if (! in_array($status, [PvitTransaction::SUCCESS, PvitTransaction::FAILED], true)) {
                return 'unsupported_status';
            }

            $transaction->update([
                'status' => $status,
                'pvit_transaction_id' => is_string($transactionId) || is_int($transactionId)
                    ? (string) $transactionId
                    : null,
                'callback_payload' => $payload,
                'callback_received_at' => now(),
            ]);

            return 'updated';
        });

        if ($result === 'unknown') {
            Log::warning('PVit callback references an unknown transaction.', [
                'reference' => $logReference,
            ]);
        } elseif ($result === 'unsupported_status') {
            Log::warning('PVit callback has an unsupported status.', [
                'reference' => $logReference,
                'status' => $logStatus,
            ]);
        }

        return $this->acknowledge($transactionId, $code);
    }

    private function acknowledge(mixed $transactionId, mixed $code): JsonResponse
    {
        return response()->json([
            'transactionId' => $transactionId,
            'responseCode' => $code,
        ], 200);
    }
}
