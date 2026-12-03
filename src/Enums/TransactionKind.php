<?php

namespace Simonet85\LaravelSasPay\Enums;

enum TransactionKind: string
{
    case Payin = 'payin';
    case Payout = 'payout';
    case Transfer = 'transfer';
    case Checkout = 'checkout';

    /**
     * Infer the kind from the flow direction or transaction type returned by SasPay.
     */
    public static function fromApi(?string $flowDirection, ?string $transactionType = null): self
    {
        $direction = strtoupper(trim((string) $flowDirection));
        $type = strtoupper(trim((string) $transactionType));

        if ($direction === 'OUTBOUND' || $type === 'RETRAIT') {
            return self::Payout;
        }

        if ($type === 'TRANSFERT') {
            return self::Transfer;
        }

        return self::Payin;
    }
}
