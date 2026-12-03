<?php

namespace Simonet85\LaravelSasPay\Events;

use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;
use Simonet85\LaravelSasPay\Models\SasPayTransaction;

/**
 * The signed webhook announced a success, but the configured mode requires an
 * explicit GET /payments/{id}/verify/ returning SUCCESS before delivering.
 */
class SasPayPaymentRequiresVerification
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
