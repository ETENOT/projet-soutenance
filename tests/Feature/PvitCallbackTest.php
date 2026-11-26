<?php

namespace Tests\Feature;

use App\Models\PvitTransaction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class PvitCallbackTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Http::fake();
    }

    public function test_success_callback_updates_transaction_and_returns_dynamic_acknowledgement(): void
    {
        $transaction = $this->createPendingTransaction('REFERENCE0001');
        $payload = [
            'transactionId' => 'PVIT-TX-001',
            'merchantReferenceId' => $transaction->reference,
            'status' => PvitTransaction::SUCCESS,
            'amount' => 1000,
            'customerID' => 'CUSTOMER-001',
            'fees' => 0,
            'totalAmount' => 1000,
            'chargeOwner' => 'CUSTOMER',
            'freeInfo' => 'fixture',
            'transactionOperation' => 'PAYMENT',
            'code' => 741,
            'operator' => 'AIRTEL_MONEY',
            'accountOperationCode' => 'ACCOUNT-001',
            'operatorOwnerCharge' => 'CUSTOMER',
            'operatorFees' => 0,
            'amountCredited' => 1000,
        ];

        $this->postJson('/api/pvit/callback', $payload)
            ->assertOk()
            ->assertExactJson([
                'transactionId' => 'PVIT-TX-001',
                'responseCode' => 741,
            ]);

        $transaction->refresh();

        $this->assertSame(PvitTransaction::SUCCESS, $transaction->status);
        $this->assertSame('PVIT-TX-001', $transaction->pvit_transaction_id);
        $this->assertSame($payload, $transaction->callback_payload);
        $this->assertNotNull($transaction->callback_received_at);
    }

    public function test_failed_callback_marks_transaction_failed(): void
    {
        $transaction = $this->createPendingTransaction('REFERENCE0002');

        $this->postJson('/api/pvit/callback', [
            'transactionId' => 'PVIT-TX-002',
            'merchantReferenceId' => $transaction->reference,
            'status' => PvitTransaction::FAILED,
            'code' => 527,
        ])
            ->assertOk()
            ->assertExactJson([
                'transactionId' => 'PVIT-TX-002',
                'responseCode' => 527,
            ]);

        $this->assertDatabaseHas('pvit_transactions', [
            'id' => $transaction->id,
            'status' => PvitTransaction::FAILED,
            'pvit_transaction_id' => 'PVIT-TX-002',
        ]);
    }

    public function test_duplicate_callback_does_not_change_a_final_transaction(): void
    {
        $transaction = $this->createPendingTransaction('REFERENCE0003');
        $originalPayload = [
            'transactionId' => 'PVIT-TX-003',
            'merchantReferenceId' => $transaction->reference,
            'status' => PvitTransaction::SUCCESS,
            'code' => 623,
        ];

        $this->postJson('/api/pvit/callback', $originalPayload)->assertOk();
        $transaction->refresh();
        $firstCallbackAt = $transaction->callback_received_at;

        $this->postJson('/api/pvit/callback', [
            'transactionId' => 'PVIT-TX-OTHER',
            'merchantReferenceId' => $transaction->reference,
            'status' => PvitTransaction::FAILED,
            'code' => 751,
        ])->assertOk()->assertExactJson([
            'transactionId' => 'PVIT-TX-OTHER',
            'responseCode' => 751,
        ]);

        $transaction->refresh();

        $this->assertSame(PvitTransaction::SUCCESS, $transaction->status);
        $this->assertSame('PVIT-TX-003', $transaction->pvit_transaction_id);
        $this->assertSame($originalPayload, $transaction->callback_payload);
        $this->assertEquals($firstCallbackAt, $transaction->callback_received_at);
    }

    public function test_unknown_reference_is_acknowledged_with_received_values(): void
    {
        $this->postJson('/api/pvit/callback', [
            'transactionId' => 'PVIT-TX-UNKNOWN',
            'merchantReferenceId' => 'UNKNOWNREFERENCE',
            'status' => PvitTransaction::SUCCESS,
            'code' => 819,
        ])
            ->assertOk()
            ->assertExactJson([
                'transactionId' => 'PVIT-TX-UNKNOWN',
                'responseCode' => 819,
            ]);

        $this->assertDatabaseCount('pvit_transactions', 0);
    }

    private function createPendingTransaction(string $reference): PvitTransaction
    {
        return PvitTransaction::create([
            'reference' => $reference,
            'operator' => 'AIRTEL_MONEY',
            'amount' => 1000,
            'customer_phone' => '24100000000',
            'status' => PvitTransaction::PENDING,
        ]);
    }
}
