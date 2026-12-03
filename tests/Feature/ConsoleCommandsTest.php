<?php

namespace Simonet85\LaravelSasPay\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use Simonet85\LaravelSasPay\Enums\TransactionStatus;
use Simonet85\LaravelSasPay\Events\SasPayPaymentSucceeded;
use Simonet85\LaravelSasPay\Models\SasPayTransaction;
use Simonet85\LaravelSasPay\Tests\TestCase;

class ConsoleCommandsTest extends TestCase
{
    use RefreshDatabase;

    public function test_doctor_reports_a_healthy_configuration(): void
    {
        Http::fake([
            '*countries*' => Http::response(['success' => true, 'data' => [['id' => 'BJ'], ['id' => 'CM']]]),
            '*my-rates*' => Http::response(['success' => true, 'data' => [['id' => '1']]]),
        ]);

        $this->artisan('saspay:doctor')
            ->expectsOutputToContain('Public API:  OK (2 countries)')
            ->expectsOutputToContain('Auth API:    OK (1 network rates)')
            ->assertExitCode(0);
    }

    public function test_doctor_fails_when_the_api_key_is_missing(): void
    {
        Http::fake(['*' => Http::response(['success' => true, 'data' => []])]);

        config(['saspay.api_key' => '']);
        $this->app->forgetInstance(\Simonet85\LaravelSasPay\SasPayClient::class);

        $this->artisan('saspay:doctor')
            ->expectsOutputToContain('SASPAY_API_KEY is missing.')
            ->assertExitCode(1);
    }

    public function test_doctor_fails_when_the_api_is_unreachable(): void
    {
        Http::fake(['*' => Http::response(['message' => 'Boom'], 500)]);

        $this->artisan('saspay:doctor')
            ->expectsOutputToContain('Public API:')
            ->assertExitCode(1);
    }

    public function test_verify_pending_settles_an_open_payment(): void
    {
        Event::fake();

        $transaction = SasPayTransaction::factory()->create([
            'amount' => '100.00',
            'status' => TransactionStatus::Pending,
        ]);

        Http::fake([
            '*verify*' => Http::response(['success' => true, 'data' => [
                'id' => $transaction->provider_id,
                'status' => 'success',
            ]]),
        ]);

        $this->artisan('saspay:verify-pending')->assertExitCode(0);

        $fresh = $transaction->fresh();
        $this->assertTrue($fresh->isPaid());
        $this->assertNotNull($fresh->paid_at);
        Event::assertDispatched(SasPayPaymentSucceeded::class);
    }

    public function test_verify_pending_uses_the_payout_endpoint_for_payouts(): void
    {
        $transaction = SasPayTransaction::factory()->payout()->create(['status' => TransactionStatus::Pending]);

        Http::fake([
            '*verify*' => Http::response(['success' => true, 'data' => [
                'id' => $transaction->provider_id,
                'status' => 'success',
            ]]),
        ]);

        $this->artisan('saspay:verify-pending')->assertExitCode(0);

        Http::assertSent(fn (Request $request) => str_contains(
            $request->url(),
            '/payouts/'.$transaction->provider_id.'/verify/',
        ));
    }

    public function test_verify_pending_keeps_processing_transactions_untouched(): void
    {
        $transaction = SasPayTransaction::factory()->processing()->create();

        Http::fake([
            '*verify*' => Http::response(['success' => true, 'data' => [
                'id' => $transaction->provider_id,
                'status' => 'processing',
            ]]),
        ]);

        $this->artisan('saspay:verify-pending')
            ->expectsOutputToContain('(unchanged)')
            ->assertExitCode(0);

        $this->assertSame(TransactionStatus::Processing, $transaction->fresh()->statusValue());
    }

    public function test_verify_pending_reports_api_failures(): void
    {
        SasPayTransaction::factory()->create(['status' => TransactionStatus::Pending]);

        Http::fake(['*' => Http::response(['message' => 'Boom'], 500)]);

        $this->artisan('saspay:verify-pending')->assertExitCode(1);
    }

    public function test_verify_pending_handles_an_empty_queue(): void
    {
        Http::fake();

        $this->artisan('saspay:verify-pending')
            ->expectsOutputToContain('No open SasPay transactions.')
            ->assertExitCode(0);

        Http::assertNothingSent();
    }

    public function test_verify_pending_can_target_a_single_transaction(): void
    {
        $target = SasPayTransaction::factory()->create(['status' => TransactionStatus::Pending]);
        $other = SasPayTransaction::factory()->create(['status' => TransactionStatus::Pending]);

        Http::fake([
            '*verify*' => Http::response(['success' => true, 'data' => [
                'id' => $target->provider_id,
                'status' => 'success',
            ]]),
        ]);

        $this->artisan('saspay:verify-pending', ['--id' => $target->provider_id])->assertExitCode(0);

        Http::assertSentCount(1);
        $this->assertTrue($target->fresh()->isPaid());
        $this->assertSame(TransactionStatus::Pending, $other->fresh()->statusValue());
    }

    public function test_test_payment_creates_a_softpay_payment_and_prints_the_checkout_url(): void
    {
        Http::fake([
            '*softpay*' => Http::response(['success' => true, 'data' => [
                'id' => 'pay_9',
                'status' => 'pending',
                'checkout_url' => 'https://checkout.saspay.test/9',
            ]]),
            '*verify*' => Http::response(['success' => true, 'data' => ['status' => 'success']]),
        ]);

        $this->artisan('saspay:test-payment')
            ->expectsOutputToContain('Payment created: pay_9')
            ->expectsOutputToContain('The customer must be redirected to: https://checkout.saspay.test/9')
            ->expectsOutputToContain('Verification status: success')
            ->assertExitCode(0);

        Http::assertSent(fn (Request $request) => str_contains($request->url(), '/payments/softpay/')
            && $request->data()['amount'] === '1000.00'
            && $request->data()['currency'] === 'XOF');
    }

    public function test_test_payment_refuses_to_run_against_live_without_force(): void
    {
        config(['saspay.environment' => 'live']);
        Http::fake();

        $this->artisan('saspay:test-payment')
            ->expectsOutputToContain('Refusing to create a real payment')
            ->assertExitCode(1);

        Http::assertNothingSent();
    }
}
