<?php

namespace Simonet85\LaravelSasPay\Events;

use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;
use Simonet85\LaravelSasPay\Models\SasPayTransaction;

class SasPayPaymentSucceeded
{
    use Dispatchable, SerializesModels;

    /**
     * @param  array<string, mixed>  $data
     */
    public function __construct(
        public SasPayTransaction $transaction,
        public array $data = [],
    ) {
    }
}
