<?php

namespace Simonet85\LaravelSasPay\Tests\Unit;

use PHPUnit\Framework\TestCase;
use Simonet85\LaravelSasPay\Exceptions\WebhookVerificationException;
use Simonet85\LaravelSasPay\Support\Query;
use Simonet85\LaravelSasPay\Webhooks\WebhookPayload;
use Simonet85\LaravelSasPay\Webhooks\WebhookSignatureVerifier;

class WebhookSignatureVerifierTest extends TestCase
{
    private const SECRET = 'whsec_test_secret';

    private function sign(string $body, string $timestamp, string $secret = self::SECRET): string
    {
        return hash_hmac('sha256', $timestamp.'.'.$body, $secret);
    }

    public function test_a_valid_signature_passes(): void
    {
        $body = '{"event":"transaction.completed","data":{"id":"tx-1"}}';
        $timestamp = (string) time();

        $verifier = new WebhookSignatureVerifier(self::SECRET);

        $verifier->verify($body, $this->sign($body, $timestamp), $timestamp);

        $this->assertTrue($verifier->isValid($body, $this->sign($body, $timestamp), $timestamp));
    }

    public function test_the_comparison_is_case_insensitive_on_the_hex_signature(): void
    {
        $body = '{"event":"webhook.test"}';
        $timestamp = (string) time();

        (new WebhookSignatureVerifier(self::SECRET))
            ->verify($body, strtoupper($this->sign($body, $timestamp)), $timestamp);

        $this->addToAssertionCount(1);
    }

    public function test_a_wrong_signature_is_rejected_with_a_401(): void
    {
        $body = '{"event":"webhook.test"}';
        $timestamp = (string) time();
        $wrong = $this->sign($body, $timestamp, 'another_secret');

        try {
            (new WebhookSignatureVerifier(self::SECRET))->verify($body, $wrong, $timestamp);
            $this->fail('The signature should have been rejected.');
        } catch (WebhookVerificationException $exception) {
            $this->assertSame(401, $exception->httpStatus());
            $this->assertSame('invalid_webhook_signature', $exception->errorCode());
        }
    }

    public function test_a_tampered_body_is_rejected(): void
    {
        $timestamp = (string) time();
        $signature = $this->sign('{"event":"webhook.test"}', $timestamp);

        $this->expectException(WebhookVerificationException::class);

        (new WebhookSignatureVerifier(self::SECRET))
            ->verify('{"event":"transaction.completed"}', $signature, $timestamp);
    }

    public function test_a_stale_timestamp_is_rejected_with_a_400(): void
    {
        $body = '{"event":"webhook.test"}';
        $timestamp = (string) (time() - 301);

        $this->expectException(WebhookVerificationException::class);

        try {
            (new WebhookSignatureVerifier(self::SECRET))->verify($body, $this->sign($body, $timestamp), $timestamp);
        } catch (WebhookVerificationException $exception) {
            $this->assertSame(400, $exception->httpStatus());

            throw $exception;
        }
    }

    public function test_missing_headers_are_rejected_with_a_400(): void
    {
        $this->expectException(WebhookVerificationException::class);

        try {
            (new WebhookSignatureVerifier(self::SECRET))->verify('{}', '', '');
        } catch (WebhookVerificationException $exception) {
            $this->assertSame(400, $exception->httpStatus());

            throw $exception;
        }
    }

    public function test_a_non_numeric_timestamp_is_rejected(): void
    {
        $this->expectException(WebhookVerificationException::class);

        (new WebhookSignatureVerifier(self::SECRET))->verify('{}', 'abcdef', 'yesterday');
    }

    public function test_a_missing_secret_is_rejected(): void
    {
        $this->expectException(WebhookVerificationException::class);

        try {
            (new WebhookSignatureVerifier(''))->verify('{}', 'abcdef', (string) time());
        } catch (WebhookVerificationException $exception) {
            $this->assertSame(401, $exception->httpStatus());

            throw $exception;
        }
    }

    public function test_is_valid_returns_false_instead_of_throwing(): void
    {
        $verifier = new WebhookSignatureVerifier(self::SECRET);

        $this->assertFalse($verifier->isValid('{}', 'deadbeef', (string) time()));
    }

    public function test_webhook_payload_reads_provider_fields(): void
    {
        $payload = WebhookPayload::fromArray([
            'event' => 'transaction.completed',
            'data' => [
                'id' => 'tx-42',
                'status' => 'success',
                'amount' => '2500.00',
                'currency' => 'XOF',
                'type' => 'DEPOT',
            ],
        ]);

        $this->assertTrue($payload->isTransactionEvent());
        $this->assertSame('tx-42', $payload->providerId());
        $this->assertSame('success', $payload->status());
        $this->assertSame('2500.00', $payload->amount());
        $this->assertSame('XOF', $payload->currency());
        $this->assertSame('DEPOT', $payload->type());
    }

    public function test_webhook_payload_falls_back_to_other_identifiers(): void
    {
        $payload = WebhookPayload::fromArray([
            'event' => 'transaction.failed',
            'data' => ['transaction_id' => 'tx-7', 'requested_amount' => '100.00'],
        ]);

        $this->assertSame('tx-7', $payload->providerId());
        $this->assertSame('100.00', $payload->amount());
    }

    public function test_webhook_payload_handles_non_transaction_events(): void
    {
        $payload = WebhookPayload::fromArray(['event' => 'settlement.completed', 'data' => []]);

        $this->assertFalse($payload->isTransactionEvent());
        $this->assertNull($payload->providerId());
    }

    public function test_query_clean_drops_nulls_and_empty_strings_only(): void
    {
        $this->assertSame(
            ['page' => 2, 'active' => false, 'amount' => 0],
            Query::clean(['page' => 2, 'active' => false, 'amount' => 0, 'search' => '', 'cursor' => null]),
        );
    }
}
