<?php

namespace App\Console\Commands;

use App\Services\PvitPaymentService;
use Illuminate\Console\Command;
use InvalidArgumentException;
use RuntimeException;

class PvitSandboxPayment extends Command
{
    protected $signature = 'pvit:sandbox-payment
        {operator : AIRTEL_MONEY or MOOV_MONEY}
        {amount : Positive amount in XAF}
        {phone : Customer phone number}
        {--free-info= : PVit free_info value}
        {--product= : PVit product value}
        {--confirm-sandbox : Confirm that PVIT_BASE_URL points to the sandbox}';

    protected $description = 'Submit one PVit sandbox payment from a local environment.';

    public function handle(PvitPaymentService $paymentService): int
    {
        if (! app()->environment('local')) {
            $this->error('This command is available only in the local environment.');

            return self::FAILURE;
        }

        if (! $this->option('confirm-sandbox')) {
            $this->error('Pass --confirm-sandbox after verifying PVIT_BASE_URL points to the sandbox.');

            return self::FAILURE;
        }

        $freeInfo = $this->option('free-info');
        $product = $this->option('product');

        if (! is_string($freeInfo) || trim($freeInfo) === '' || ! is_string($product) || trim($product) === '') {
            $this->error('Provide the PVit --free-info and --product values.');

            return self::FAILURE;
        }

        try {
            $transaction = $paymentService->createPayment(
                $this->argument('amount'),
                $this->argument('phone'),
                $this->argument('operator'),
                $freeInfo,
                $product
            );
        } catch (InvalidArgumentException|RuntimeException $exception) {
            $this->error($exception->getMessage());

            return self::FAILURE;
        }

        $this->info('PVit payment request submitted; transaction remains PENDING until confirmation.');
        $this->line('Reference: ' . $transaction->reference);
        $this->line(
            $transaction->amount <= 1000
                ? 'Sandbox expectation: success (amount is at most 1000 XAF).'
                : 'Sandbox expectation: failure (amount is above 1000 XAF).'
        );

        return self::SUCCESS;
    }
}
