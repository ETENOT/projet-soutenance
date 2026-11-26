<?php

namespace App\Services;

use App\Models\PvitTransaction;
use LogicException;

class PvitStatusService
{
    /**
     * TODO: Implement PVit Check Status v1 after confirming its HTTP method,
     * parameters, authentication requirements, and response format.
     */
    public function checkStatus(PvitTransaction $transaction): never
    {
        throw new LogicException('PVit Check Status protocol must be confirmed before implementation.');
    }
}
