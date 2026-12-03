<?php

namespace Simonet85\LaravelSasPay\Events;

use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

/**
 * Dispatched for every signature-verified webhook delivery.
 */
class SasPayWebhookReceived
{
    use Dispatchable, SerializesModels;

    /**
     * @param  array<string, mixed>  $data
     */
    public function __construct(
        public string $event,
        public array $data = [],
    ) {
    }
}
