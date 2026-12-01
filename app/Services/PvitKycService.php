<?php

namespace App\Services;

use Illuminate\Support\Facades\Http;
use RuntimeException;

// API KYC PVit (exigée pour ouvrir la production)
class PvitKycService
{
    public function performKyc(string $phone, string $operator = 'AIRTEL_MONEY'): array
    {
        $baseUrl = trim((string) config('pvit.base_url'));
        $kycCode = trim((string) config('pvit.code_url_kyc'));

        if ($baseUrl === '' || $kycCode === '') {
            throw new RuntimeException('PVit KYC is not fully configured.');
        }

        $response = Http::withHeaders(['X-Secret' => app(PvitAuthService::class)->getSecret()])
            ->acceptJson()
            ->timeout(20)
            ->get(rtrim($baseUrl, '/') . '/v2/' . trim($kycCode, '/') . '/kyc', [
                'customerAccountNumber' => $phone,
                'operatorCode' => $operator,
            ]);

        if (! $response->successful()) {
            throw new RuntimeException('PVit KYC failed with HTTP status ' . $response->status() . '.');
        }

        return (array) $response->json();
    }
}