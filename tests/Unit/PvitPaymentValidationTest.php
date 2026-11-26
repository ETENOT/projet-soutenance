<?php

namespace Tests\Unit;

use App\Services\PvitPaymentService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Http;
use InvalidArgumentException;
use Tests\TestCase;

class PvitPaymentValidationTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Http::fake();
    }

    public function test_payment_service_rejects_invalid_inputs_before_sending_requests(): void
    {
        $service = app(PvitPaymentService::class);
        $invalidInputs = [
            [0, '24100000000', 'AIRTEL_MONEY'],
            [100, '241-000-0000', 'AIRTEL_MONEY'],
            [100, '24100000000', 'UNSUPPORTED'],
        ];

        foreach ($invalidInputs as [$amount, $phone, $operator]) {
            try {
                $service->createPayment(
                    $amount,
                    $phone,
                    $operator,
                    'fixture-free-info',
                    'fixture-product'
                );

                $this->fail('Expected invalid payment input to be rejected.');
            } catch (InvalidArgumentException) {
                $this->assertTrue(true);
            }
        }

        Http::assertNothingSent();
    }

    public function test_sandbox_payment_command_refuses_non_local_environment(): void
    {
        $this->artisan('pvit:sandbox-payment', [
            'operator' => 'AIRTEL_MONEY',
            'amount' => '1000',
            'phone' => '24100000000',
            '--free-info' => 'fixture-free-info',
            '--product' => 'fixture-product',
            '--confirm-sandbox' => true,
        ])->assertExitCode(Command::FAILURE);

        Http::assertNothingSent();
    }
}
