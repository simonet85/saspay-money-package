<?php

namespace Simonet85\LaravelSasPay\Exceptions;

use Exception;
use Throwable;

class SasPayException extends Exception
{
    /**
     * @param  array<string, mixed>  $context
     */
    public function __construct(
        string $message = 'The SasPay request failed.',
        protected ?string $errorCode = null,
        protected array $context = [],
        ?Throwable $previous = null,
    ) {
        parent::__construct($message, 0, $previous);
    }

    /**
     * The stable error code returned by SasPay, when available
     * (e.g. "insufficient_balance", "ip_not_whitelisted").
     */
    public function errorCode(): ?string
    {
        return $this->errorCode;
    }

    /**
     * @return array<string, mixed>
     */
    public function context(): array
    {
        return $this->context;
    }
}
