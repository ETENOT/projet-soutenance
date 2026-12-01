<?php

namespace App\Console\Commands;

use App\Services\PvitKycService;
use Illuminate\Console\Command;
use Throwable;

class PvitKyc extends Command
{
    protected $signature = 'pvit:kyc {phone} {operator=AIRTEL_MONEY}';

    protected $description = "Interroge l'API KYC de PVit pour un numéro.";

    public function handle(PvitKycService $service): int
    {
        try {
            $data = $service->performKyc($this->argument('phone'), $this->argument('operator'));
        } catch (Throwable $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }

        $this->line(json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));

        return self::SUCCESS;
    }
}