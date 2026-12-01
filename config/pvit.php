<?php

return [
    'base_url' => env('PVIT_BASE_URL', 'https://api.mypvit.pro'),
    'code_url_secret' => env('PVIT_CODE_URL_SECRET', ''),
    'code_url_payment' => env('PVIT_CODE_URL_PAYMENT', ''),
    'code_url_status' => env('PVIT_CODE_URL_STATUS', ''),
    'code_url_kyc' => env('PVIT_CODE_URL_KYC', ''),
    'account_code' => env('PVIT_ACCOUNT_CODE', ''),
    'secret_password' => env('PVIT_SECRET_PASSWORD', ''),
    'callback_url_code' => env('PVIT_CALLBACK_URL_CODE', ''),

    // Test uniquement (APP_ENV=local) : montant envoyé à PVit à la place du vrai prix
    'test_amount' => env('PVIT_TEST_AMOUNT'),

    'operator_codes' => [
        'AIRTEL_MONEY' => 'AIRTEL_MONEY',
        // À VÉRIFIER AUPRÈS DE PVIT.
        'MOOV_MONEY' => 'MOOV_MONEY',
    ],
];