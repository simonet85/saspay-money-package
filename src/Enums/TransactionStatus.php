<?php

namespace Simonet85\LaravelSasPay\Enums;

enum TransactionStatus: string
{
    case Pending = 'pending';
    case Processing = 'processing';
    case Paid = 'paid';
    case Failed = 'failed';
    case Cancelled = 'cancelled';
    case Expired = 'expired';
    case Refunded = 'refunded';

    /**
     * Map a SasPay API status (or a webhook status) to a local status.
     * An unknown status is treated as pending: it must never credit or fail a payment.
     */
    public static function fromApi(?string $status): self
    {
        return match (strtolower(trim((string) $status))) {
            'success', 'successful', 'complete', 'completed', 'paid' => self::Paid,
            'failure', 'failed', 'declined', 'error' => self::Failed,
            'cancelled', 'canceled' => self::Cancelled,
            'expired' => self::Expired,
            'refunded' => self::Refunded,
            'processing', 'requires_verification', 'pending_verification' => self::Processing,
            default => self::Pending,
        };
    }

    public function isFinal(): bool
    {
        return match ($this) {
            self::Paid, self::Failed, self::Cancelled, self::Expired, self::Refunded => true,
            default => false,
        };
    }

    public function isOpen(): bool
    {
        return ! $this->isFinal();
    }

    public function isSuccessful(): bool
    {
        return $this === self::Paid;
    }

    public function canTransitionTo(self $target): bool
    {
        if ($this === $target) {
            return true;
        }

        return match ($this) {
            self::Pending => in_array($target, [
                self::Processing, self::Paid, self::Failed, self::Cancelled, self::Expired,
            ], true),
            self::Processing => in_array($target, [
                self::Paid, self::Failed, self::Cancelled, self::Expired,
            ], true),
            self::Paid => $target === self::Refunded,
            default => false,
        };
    }

    /**
     * Statuses that are still awaiting a final outcome.
     *
     * @return array<int, string>
     */
    public static function openValues(): array
    {
        return array_values(array_map(
            static fn (self $status) => $status->value,
            array_filter(self::cases(), static fn (self $status) => $status->isOpen()),
        ));
    }
}
