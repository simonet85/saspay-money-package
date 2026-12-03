<?php

namespace Simonet85\LaravelSasPay\Webhooks;

use Simonet85\LaravelSasPay\Exceptions\WebhookVerificationException;

class WebhookSignatureVerifier
{
    public function __construct(
        protected ?string $secret = null,
        protected int $toleranceSeconds = 300,
    ) {
    }

    /**
     * Verify a SasPay webhook delivery.
     *
     * The signature covers "{timestamp}.{raw body}" with HMAC SHA-256, hex
     * encoded and lowercase. The raw body must be the exact bytes received:
     * re-serializing the decoded payload would break the comparison.
     *
     * @throws WebhookVerificationException
     */
    public function verify(string $rawBody, string $signature, string $timestamp): void
    {
        if (trim((string) $this->secret) === '') {
            throw new WebhookVerificationException('The SasPay webhook secret is not configured.', 401);
        }

        if ($signature === '' || $timestamp === '') {
            throw new WebhookVerificationException('Missing X-Webhook-Signature or X-Webhook-Timestamp header.', 400);
        }

        if (! ctype_digit($timestamp)) {
            throw new WebhookVerificationException('Invalid X-Webhook-Timestamp header.', 400);
        }

        if (abs(time() - (int) $timestamp) > $this->toleranceSeconds) {
            throw new WebhookVerificationException('The webhook timestamp is outside the allowed tolerance.', 400);
        }

        if (! ctype_xdigit($signature)) {
            throw new WebhookVerificationException('Invalid webhook signature format.', 401);
        }

        $expected = hash_hmac('sha256', $timestamp.'.'.$rawBody, (string) $this->secret);

        if (! hash_equals($expected, strtolower($signature))) {
            throw new WebhookVerificationException('Invalid webhook signature.', 401);
        }
    }

    public function isValid(string $rawBody, string $signature, string $timestamp): bool
    {
        try {
            $this->verify($rawBody, $signature, $timestamp);

            return true;
        } catch (WebhookVerificationException) {
            return false;
        }
    }
}
