<?php

namespace Simonet85\LaravelSasPay\Enums;

enum WebhookEvent: string
{
    case TransactionCreated = 'transaction.created';
    case TransactionSuccess = 'transaction.success';
    case TransactionFailed = 'transaction.failed';
    case TransactionCancelled = 'transaction.cancelled';

    case SettlementRequested = 'settlement.requested';
    case SettlementApproved = 'settlement.approved';
    case SettlementSuccess = 'settlement.success';
    case SettlementFailed = 'settlement.failed';
    case SettlementCancelled = 'settlement.cancelled';

    case WalletTransferRequested = 'wallet_transfer.requested';
    case WalletTransferCompleted = 'wallet_transfer.completed';
    case WalletTransferRejected = 'wallet_transfer.rejected';

    case WebhookTest = 'webhook.test';

    /**
     * The event family, i.e. the part before the first dot ("transaction", "settlement", ...).
     */
    public function family(): string
    {
        return explode('.', $this->value, 2)[0];
    }

    public function isTransactionEvent(): bool
    {
        return $this->family() === 'transaction';
    }

    public function isWalletTransferEvent(): bool
    {
        return $this->family() === 'wallet_transfer';
    }

    public function isTestEvent(): bool
    {
        return $this === self::WebhookTest;
    }
}
