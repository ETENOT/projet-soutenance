<?php

return [
    'base_url' => env('PVIT_BASE_URL', ''),
    'code_url_secret' => env('PVIT_CODE_URL_SECRET', ''),
    'code_url_payment' => env('PVIT_CODE_URL_PAYMENT', ''),
    'code_url_status' => env('PVIT_CODE_URL_STATUS', ''),
    'code_url_kyc' => env('PVIT_CODE_URL_KYC', ''),
    'account_code' => env('PVIT_ACCOUNT_CODE', ''),
    'secret_password' => env('PVIT_SECRET_PASSWORD', ''),
    'callback_url_code' => env('PVIT_CALLBACK_URL_CODE', ''),

    'operator_codes' => [
        'AIRTEL_MONEY' => 'AIRTEL_MONEY',
        // À VÉRIFIER AUPRÈS DE PVIT.
        'MOOV_MONEY' => 'MOOV_MONEY',
    ],
];
