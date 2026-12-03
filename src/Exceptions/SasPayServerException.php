<?php

namespace Simonet85\LaravelSasPay\Exceptions;

use Throwable;

class SasPayServerException extends SasPayException
{
    /**
     * @param  array<string, mixed>  $payload
     */
    public function __construct(
        string $message = 'The SasPay API returned a server error.',
        protected int $httpStatus = 500,
        ?string $errorCode = null,
        array $payload = [],
        ?Throwable $previous = null,
    ) {
        parent::__construct($message, $errorCode, ['payload' => $payload], $previous);
    }

    public function status(): int
    {
        return $this->httpStatus;
    }
}
