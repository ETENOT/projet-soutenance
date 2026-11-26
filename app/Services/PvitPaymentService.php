<?php

namespace App\Services;

use App\Models\PvitTransaction;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use InvalidArgumentException;
use RuntimeException;

class PvitPaymentService
{
    public function createPayment(
        mixed $amount,
        string $customerPhone,
        string $operator,
        string $freeInfo,
        string $product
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

        // TODO: Confirm PVit's phone-number format; until then, only non-empty digits are accepted.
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
            ])->post($url, $payload);
        } catch (ConnectionException) {
            $transaction->update(['status' => PvitTransaction::FAILED]);
            Log::warning('PVit payment request failed due to a connection error.');

            throw new RuntimeException('PVit payment request could not be completed.');
        }

        if (! $response->successful()) {
            $transaction->update(['status' => PvitTransaction::FAILED]);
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

        // A successful HTTP response leaves the transaction pending until a callback or status check confirms it.
        // TODO: Confirm how PVit signals application-level errors in a successful HTTP response.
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
