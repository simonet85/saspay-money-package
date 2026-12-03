<?php

namespace Simonet85\LaravelSasPay\Exceptions;

use Throwable;

class SasPayRateLimitException extends SasPayRequestException
{
    /**
     * @param  array<string, mixed>  $validationErrors
     * @param  array<string, mixed>  $payload
     */
    public function __construct(
        string $message = 'Too many requests to the SasPay API.',
        int $httpStatus = 429,
        ?string $errorCode = null,
        array $validationErrors = [],
        array $payload = [],
        ?Throwable $previous = null,
        protected ?int $retryAfterSeconds = null,
    ) {
        parent::__construct($message, $httpStatus, $errorCode, $validationErrors, $payload, $previous);
    }

    /**
     * Value of the Retry-After header, in seconds, when provided by the API.
     */
    public function retryAfter(): ?int
    {
        return $this->retryAfterSeconds;
    }
}
