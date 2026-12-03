<?php

namespace Simonet85\LaravelSasPay\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Simonet85\LaravelSasPay\Enums\TransactionStatus;
use Simonet85\LaravelSasPay\Events\SasPayPaymentFailed;
use Simonet85\LaravelSasPay\Events\SasPayPaymentRequiresVerification;
use Simonet85\LaravelSasPay\Events\SasPayPaymentSucceeded;
use Simonet85\LaravelSasPay\Events\SasPayWebhookReceived;
use Simonet85\LaravelSasPay\Models\SasPayTransaction;
use Simonet85\LaravelSasPay\Tests\TestCase;
use Illuminate\Support\Facades\Event;

class WebhookTest extends TestCase
{
    use RefreshDatabase;

    private const SECRET = 'whsec_test_secret';

    private function deliver(array $payload, bool $validSignature = true, ?int $timestamp = null): TestResponse
    {
        $body = json_encode($payload);
        $timestamp = (string) ($timestamp ?? time());
        $signature = $validSignature
            ? hash_hmac('sha256', $timestamp.'.'.$body, self::SECRET)
            : 'deadbeef';

        return $this->call('POST', '/api/saspay/webhook', [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_ACCEPT' => 'application/json',
            'HTTP_X_WEBHOOK_SIGNATURE' => $signature,
            'HTTP_X_WEBHOOK_TIMESTAMP' => $timestamp,
        ], $body);
    }

    private function paymentEvent(string $event, SasPayTransaction $transaction, array $overrides = []): array
    {
        return [
            'event' => $event,
            'data' => array_merge([
                'id' => $transaction->provider_id,
                'status' => 'success',
                'amount' => (string) $transaction->amount,
                'currency' => $transaction->currency,
            ], $overrides),
        ];
    }

    public function test_an_invalid_signature_is_rejected_with_a_401(): void
    {
        $response = $this->deliver(['event' => 'webhook.test', 'data' => []], validSignature: false);

        $response->assertStatus(401)->assertJsonPath('status', 'error');
    }

    public function test_a_stale_timestamp_is_rejected_with_a_400(): void
    {
        $response = $this->deliver(['event' => 'webhook.test', 'data' => []], timestamp: time() - 400);

        $response->assertStatus(400)->assertJsonPath('status', 'error');
    }

    public function test_a_missing_signature_is_rejected(): void
    {
        $body = json_encode(['event' => 'webhook.test', 'data' => []]);

        $response = $this->call('POST', '/api/saspay/webhook', [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_ACCEPT' => 'application/json',
        ], $body);

        $response->assertStatus(400);
    }

    public function test_a_signature_over_the_exact_raw_body_is_required(): void
    {
        $signed = '{"event":"webhook.test","data":{}}';
        $timestamp = (string) time();
        $signature = hash_hmac('sha256', $timestamp.'.'.$signed, self::SECRET);

        $response = $this->call('POST', '/api/saspay/webhook', [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_ACCEPT' => 'application/json',
            'HTTP_X_WEBHOOK_SIGNATURE' => $signature,
            'HTTP_X_WEBHOOK_TIMESTAMP' => $timestamp,
        ], '{"event":"webhook.test", "data":{}}');

        $response->assertStatus(401);
    }

    public function test_a_malformed_payload_is_rejected_with_a_400(): void
    {
        $body = 'not-json';
        $timestamp = (string) time();

        $response = $this->call('POST', '/api/saspay/webhook', [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_ACCEPT' => 'application/json',
            'HTTP_X_WEBHOOK_SIGNATURE' => hash_hmac('sha256', $timestamp.'.'.$body, self::SECRET),
            'HTTP_X_WEBHOOK_TIMESTAMP' => $timestamp,
        ], $body);

        $response->assertStatus(400)->assertJsonPath('message', 'Invalid webhook payload.');
    }

    public function test_a_paid_webhook_credits_the_transaction_and_dispatches_events(): void
    {
        Event::fake();

        $transaction = SasPayTransaction::factory()->create([
            'amount' => '2500.00',
            'status' => TransactionStatus::Pending,
        ]);

        $response = $this->deliver($this->paymentEvent('transaction.completed', $transaction));

        $response->assertOk()->assertJsonPath('status', 'ok');

        $fresh = $transaction->fresh();
        $this->assertTrue($fresh->isPaid());
        $this->assertNotNull($fresh->paid_at);
        $this->assertSame('success', $fresh->provider_status);

        Event::assertDispatched(SasPayWebhookReceived::class);
        Event::assertDispatched(SasPayPaymentSucceeded::class, fn ($event) => $event->transaction->is($fresh));
        Event::assertNotDispatched(SasPayPaymentFailed::class);
    }

    public function test_a_duplicate_delivery_is_ignored(): void
    {
        Event::fake();

        $transaction = SasPayTransaction::factory()->create(['amount' => '2500.00']);
        $payload = $this->paymentEvent('transaction.completed', $transaction);

        $this->deliver($payload)->assertOk();
        $second = $this->deliver($payload)->assertOk();

        $second->assertJsonPath('message', 'Duplicate delivery ignored.');
        Event::assertDispatchedTimes(SasPayWebhookReceived::class, 1);
        Event::assertDispatchedTimes(SasPayPaymentSucceeded::class, 1);
    }

    public function test_non_transaction_events_are_acknowledged_without_touching_payments(): void
    {
        Event::fake();

        $response = $this->deliver(['event' => 'settlement.completed', 'data' => ['id' => 'st-1']]);

        $response->assertOk();
        Event::assertDispatched(SasPayWebhookReceived::class);
        Event::assertNotDispatched(SasPayPaymentSucceeded::class);
        $this->assertSame(0, SasPayTransaction::query()->count());
    }

    public function test_webhook_test_events_are_acknowledged(): void
    {
        $this->deliver(['event' => 'webhook.test', 'data' => ['message' => 'hello']])->assertOk();
    }

    public function test_an_unknown_transaction_is_acknowledged_with_a_202(): void
    {
        $response = $this->deliver([
            'event' => 'transaction.completed',
            'data' => ['id' => 'tx-unknown', 'status' => 'success', 'amount' => '100.00'],
        ]);

        $response->assertStatus(202);
    }

    public function test_a_transaction_event_without_an_id_is_acknowledged_with_a_202(): void
    {
        $response = $this->deliver([
            'event' => 'transaction.completed',
            'data' => ['status' => 'success'],
        ]);

        $response->assertStatus(202);
    }

    public function test_an_amount_mismatch_never_credits_the_payment(): void
    {
        Event::fake();

        $transaction = SasPayTransaction::factory()->create(['amount' => '2500.00']);

        $this->deliver($this->paymentEvent('transaction.completed', $transaction, ['amount' => '2400.00']))
            ->assertOk();

        $this->assertSame(TransactionStatus::Pending, $transaction->fresh()->statusValue());
        $this->assertNull($transaction->fresh()->paid_at);
        Event::assertNotDispatched(SasPayPaymentSucceeded::class);
    }

    public function test_verify_before_deliver_moves_the_payment_to_processing(): void
    {
        Event::fake();

        $transaction = SasPayTransaction::factory()->requiringVerification()->create([
            'amount' => '2500.00',
        ]);

        $this->deliver($this->paymentEvent('transaction.completed', $transaction))->assertOk();

        $fresh = $transaction->fresh();
        $this->assertSame(TransactionStatus::Processing, $fresh->statusValue());
        $this->assertNull($fresh->verified_at);
        Event::assertDispatched(SasPayPaymentRequiresVerification::class);
        Event::assertNotDispatched(SasPayPaymentSucceeded::class);
    }

    public function test_verify_before_deliver_can_be_enabled_by_configuration(): void
    {
        Event::fake();
        config(['saspay.webhook.require_verification' => true]);

        $transaction = SasPayTransaction::factory()->create(['amount' => '2500.00']);

        $this->deliver($this->paymentEvent('transaction.completed', $transaction))->assertOk();

        $this->assertSame(TransactionStatus::Processing, $transaction->fresh()->statusValue());
        Event::assertDispatched(SasPayPaymentRequiresVerification::class);
    }

    public function test_a_verified_payment_is_credited_after_explicit_verification(): void
    {
        Event::fake();

        $transaction = SasPayTransaction::factory()->requiringVerification()->create([
            'amount' => '2500.00',
            'verified_at' => now(),
        ]);

        $this->deliver($this->paymentEvent('transaction.completed', $transaction))->assertOk();

        $fresh = $transaction->fresh();
        $this->assertTrue($fresh->isPaid());
        $this->assertNotNull($fresh->paid_at);
        Event::assertDispatched(SasPayPaymentSucceeded::class);
    }

    public function test_a_failed_webhook_marks_the_transaction_failed(): void
    {
        Event::fake();

        $transaction = SasPayTransaction::factory()->create(['amount' => '2500.00']);

        $this->deliver($this->paymentEvent('transaction.failed', $transaction, ['status' => 'failure']))
            ->assertOk();

        $fresh = $transaction->fresh();
        $this->assertSame(TransactionStatus::Failed, $fresh->statusValue());
        $this->assertNotNull($fresh->failed_at);
        Event::assertDispatched(SasPayPaymentFailed::class);
    }

    public function test_cancelled_and_expired_webhooks_fail_the_transaction(): void
    {
        Event::fake();

        $cancelled = SasPayTransaction::factory()->create(['amount' => '100.00']);
        $expired = SasPayTransaction::factory()->create(['amount' => '100.00']);

        $this->deliver($this->paymentEvent('transaction.cancelled', $cancelled, ['status' => 'cancelled']));
        $this->deliver($this->paymentEvent('transaction.expired', $expired, ['status' => 'expired']));

        $this->assertSame(TransactionStatus::Cancelled, $cancelled->fresh()->statusValue());
        $this->assertSame(TransactionStatus::Expired, $expired->fresh()->statusValue());
        Event::assertDispatchedTimes(SasPayPaymentFailed::class, 2);
    }

    public function test_a_paid_transaction_can_be_refunded(): void
    {
        $transaction = SasPayTransaction::factory()->paid()->create(['amount' => '100.00']);

        $this->deliver($this->paymentEvent('transaction.refunded', $transaction, ['status' => 'refunded']))
            ->assertOk();

        $this->assertSame(TransactionStatus::Refunded, $transaction->fresh()->statusValue());
    }

    public function test_a_second_success_delivery_does_not_dispatch_twice(): void
    {
        Event::fake();

        $transaction = SasPayTransaction::factory()->paid()->create(['amount' => '100.00']);

        $this->deliver($this->paymentEvent('transaction.completed', $transaction, [
            'status' => 'success',
            'processed_at' => 'later',
        ]))->assertOk();

        Event::assertNotDispatched(SasPayPaymentSucceeded::class);
    }
}
