<?php

namespace Simonet85\LaravelSasPay\Exceptions;

use Throwable;

class WebhookVerificationException extends SasPayException
{
    public function __construct(
        string $message,
        protected int $httpStatus = 401,
        ?Throwable $previous = null,
    ) {
        parent::__construct($message, 'invalid_webhook_signature', [], $previous);
    }

    /**
     * Suggested HTTP status: 401 for an invalid signature, 400 for a malformed or stale request.
     */
    public function httpStatus(): int
    {
        return $this->httpStatus;
    }
}
