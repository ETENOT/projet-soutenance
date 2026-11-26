<?php

namespace App\Services;

use LogicException;

class PvitKycService
{
    /**
     * TODO: Implement /v2/{PVIT_CODE_URL_KYC}/kyc after confirming its HTTP method,
     * request parameters, authentication requirements, and response format.
     */
    public function performKyc(): never
    {
        throw new LogicException('PVit KYC protocol must be confirmed before implementation.');
    }
}
