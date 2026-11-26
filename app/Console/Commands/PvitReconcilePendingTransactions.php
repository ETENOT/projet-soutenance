<?php

namespace App\Console\Commands;

use App\Models\PvitTransaction;
use App\Services\PvitStatusService;
use Illuminate\Console\Command;

class PvitReconcilePendingTransactions extends Command
{
    protected $signature = 'pvit:check-pending';

    protected $description = 'Check PVit status for pending transactions older than three minutes.';

    public function handle(PvitStatusService $statusService): int
    {
        $transactions = PvitTransaction::query()
            ->where('status', PvitTransaction::PENDING)
            ->where('created_at', '<=', now()->subMinutes(3))
            ->orderBy('created_at')
            ->get();

        foreach ($transactions as $transaction) {
            $statusService->checkStatus($transaction);
        }

        $this->info($transactions->count() . ' pending PVit transaction(s) checked.');

        return self::SUCCESS;
    }
}
