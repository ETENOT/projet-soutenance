<?php

namespace App\Services;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use RuntimeException;

class PvitAuthService
{
    private const SECRET_CACHE_KEY = 'pvit.auth.secret';

    private const MAX_CACHE_TTL_SECONDS = 3300;

    public function getSecret(): string
    {
        $cachedSecret = Cache::get(self::SECRET_CACHE_KEY);

        if (is_string($cachedSecret) && $cachedSecret !== '') {
            return $cachedSecret;
        }

        $baseUrl = (string) config('pvit.base_url');
        $secretCode = (string) config('pvit.code_url_secret');
        $accountCode = (string) config('pvit.account_code');
        $password = (string) config('pvit.secret_password');

        if (
            trim($baseUrl) === ''
            || trim($secretCode) === ''
            || trim($accountCode) === ''
            || trim($password) === ''
        ) {
            throw new RuntimeException('PVit secret renewal is not fully configured.');
        }

        $url = rtrim($baseUrl, '/')
            . '/v2/' . trim($secretCode, '/')
            . '/renew-secret';

        try {
            $response = Http::asForm()
                ->acceptJson()
                ->post($url, [
                    'operationAccountCode' => $accountCode,
                    'password' => $password,
                ]);
        } catch (ConnectionException) {
            throw new RuntimeException('Unable to reach the PVit secret-renewal endpoint.');
        }

        if (! $response->successful()) {
            throw new RuntimeException(
                'PVit secret renewal failed with HTTP status ' . $response->status() . '.'
            );
        }

        $payload = $response->json();
        $secret = is_array($payload) ? ($payload['secret'] ?? null) : null;
        $expiresIn = is_array($payload) ? ($payload['expires_in'] ?? null) : null;

        if (! is_string($secret) || trim($secret) === '' || ! is_numeric($expiresIn)) {
            throw new RuntimeException('PVit secret renewal returned an invalid response.');
        }

        $expiresIn = (int) $expiresIn;

        if ($expiresIn <= 1) {
            throw new RuntimeException('PVit returned an invalid secret expiration period.');
        }

        $cacheTtl = min(self::MAX_CACHE_TTL_SECONDS, $expiresIn - 1);
        Cache::put(self::SECRET_CACHE_KEY, $secret, $cacheTtl);

        return $secret;
    }
}
