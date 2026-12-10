<?php

namespace Tests\Feature;

use App\Models\PvitTransaction;
use App\Services\PvitPaymentService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use RuntimeException;
use Tests\TestCase;

class PvitPaymentServiceTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Cache::forget('pvit.auth.secret');
        config([
            'pvit.base_url' => 'https://pvit.test',
            'pvit.code_url_secret' => 'secret-code',
            'pvit.code_url_payment' => 'payment-code',
            'pvit.account_code' => 'fixture-account',
            'pvit.secret_password' => 'fixture-password',
            'pvit.callback_url_code' => 'fixture-callback',
            'pvit.operator_codes' => [
                'AIRTEL_MONEY' => 'AIRTEL_MONEY',
                'MOOV_MONEY' => 'MOOV_MONEY',
            ],
        ]);
    }

    public function test_pending_provider_response_keeps_airtel_transaction_pending_and_sends_expected_payload(): void
    {
        $this->fakePvit('PENDING', 200);

        $transaction = app(PvitPaymentService::class)->createPayment(
            1000,
            '24100000000',
            'AIRTEL_MONEY',
            'fixture-free-info',
            'fixture-product'
        );

        $this->assertSame(PvitTransaction::PENDING, $transaction->fresh()->status);
        $this->assertLessThanOrEqual(20, strlen($transaction->reference));
        $this->assertMatchesRegularExpression('/^[A-Z0-9_]+$/', $transaction->reference);

        Http::assertSent(function (HttpRequest $request) use ($transaction): bool {
            return $request->url() === 'https://pvit.test/v2/payment-code/rest'
                && $request->method() === 'POST'
                && $request->hasHeader('X-Secret', 'fixture-secret')
                && $request->hasHeader('Accept', 'application/json')
                && $request->hasHeader('Content-Type', 'application/json')
                && $request->data() === [
                    'agent' => 'AGENT-1',
                    'amount' => 1000,
                    'callback_url_code' => 'fixture-callback',
                    'customer_account_number' => '24100000000',
                    'merchant_operation_account_code' => 'fixture-account',
                    'transaction_type' => 'PAYMENT',
                    'owner_charge' => 'CUSTOMER',
                    'owner_charge_operator' => 'CUSTOMER',
                    'free_info' => 'fixture-free-info',
                    'product' => 'fixture-product',
                    'operator_code' => 'AIRTEL_MONEY',
                    'reference' => $transaction->reference,
                    'service' => 'RESTFUL',
                ];
        });

        Http::assertSent(function (HttpRequest $request): bool {
            return $request->url() === 'https://pvit.test/v2/secret-code/renew-secret'
                && $request->method() === 'POST'
                && $request->data() === [
                    'operationAccountCode' => 'fixture-account',
                    'password' => 'fixture-password',
                ];
        });
    }

    public function test_moov_payment_uses_configured_operator_code(): void
    {
        $this->fakePvit('PENDING', 200);

        app(PvitPaymentService::class)->createPayment(
            '500',
            '24100000001',
            'MOOV_MONEY',
            'fixture-free-info',
            'fixture-product'
        );

        Http::assertSent(function (HttpRequest $request): bool {
            return $request->url() === 'https://pvit.test/v2/payment-code/rest'
                && $request->data()['operator_code'] === 'MOOV_MONEY';
        });
    }

    public function test_reference_collision_is_retried_before_submitting_payment(): void
    {
        $this->fakePvit('PENDING', 200);

        $collisionReference = 'PVCOLLISION00000000';
        PvitTransaction::create([
            'reference' => $collisionReference,
            'operator' => 'AIRTEL_MONEY',
            'amount' => 100,
            'customer_phone' => '24100000003',
            'status' => PvitTransaction::PENDING,
        ]);

        $attempts = 0;
        PvitTransaction::creating(function (PvitTransaction $transaction) use (&$attempts, $collisionReference): void {
            $attempts++;

            if ($attempts === 1) {
                $transaction->reference = $collisionReference;
            }
        });

        $transaction = app(PvitPaymentService::class)->createPayment(
            500,
            '24100000004',
            'AIRTEL_MONEY',
            'fixture-free-info',
            'fixture-product'
        );

        $this->assertSame(2, $attempts);
        $this->assertNotSame($collisionReference, $transaction->reference);
        $this->assertSame($transaction->reference, $transaction->fresh()->reference);

        Http::assertSent(function (HttpRequest $request) use ($transaction): bool {
            return $request->url() === 'https://pvit.test/v2/payment-code/rest'
                && $request->data()['reference'] === $transaction->reference;
        });
    }

    // Refus clair de PVit (4xx) : échec
    public function test_refused_payment_marks_transaction_failed(): void
    {
        $this->verifierErreur(422, PvitTransaction::FAILED);
    }

    // Erreur serveur (5xx) : PVit a peut-être reçu la demande, on ne conclut pas
    public function test_server_error_keeps_transaction_pending(): void
    {
        $this->verifierErreur(503, PvitTransaction::PENDING);
    }

    private function verifierErreur(int $http, string $statutAttendu): void
    {
        $this->fakePvit('provider error fixture', $http);

        try {
            app(PvitPaymentService::class)->createPayment(
                700,
                '24100000002',
                'AIRTEL_MONEY',
                'fixture-free-info',
                'fixture-product'
            );

            $this->fail('Expected the PVit request failure to be reported.');
        } catch (RuntimeException $exception) {
            $this->assertStringContainsString('HTTP status '.$http, $exception->getMessage());
        }

        $this->assertDatabaseHas('pvit_transactions', [
            'operator' => 'AIRTEL_MONEY',
            'status' => $statutAttendu,
        ]);
    }

    private function fakePvit(string $paymentBody, int $paymentStatus): void
    {
        Http::fake([
            'https://pvit.test/v2/secret-code/renew-secret' => Http::response([
                'operation_account_code' => 'fixture-account',
                'secret' => 'fixture-secret',
                'expires_in' => 3600,
            ]),
            'https://pvit.test/v2/payment-code/rest' => Http::response($paymentBody, $paymentStatus),
        ]);
    }
}
