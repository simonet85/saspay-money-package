<?php

namespace Simonet85\LaravelSasPay\Exceptions;

use Throwable;

class SasPayRequestException extends SasPayException
{
    /**
     * @param  array<string, mixed>  $validationErrors
     * @param  array<string, mixed>  $payload
     */
    public function __construct(
        string $message,
        protected int $httpStatus = 400,
        ?string $errorCode = null,
        protected array $validationErrors = [],
        array $payload = [],
        ?Throwable $previous = null,
    ) {
        parent::__construct($message, $errorCode, ['payload' => $payload], $previous);
    }

    public function status(): int
    {
        return $this->httpStatus;
    }

    /**
     * Validation errors as returned by SasPay: one entry per invalid field.
     *
     * @return array<string, mixed>
     */
    public function errors(): array
    {
        return $this->validationErrors;
    }

    /**
     * @return array<string, mixed>
     */
    public function payload(): array
    {
        $payload = $this->context['payload'] ?? [];

        return is_array($payload) ? $payload : [];
    }

    public function isIdempotencyConflict(): bool
    {
        return $this->httpStatus === 409;
    }
}
