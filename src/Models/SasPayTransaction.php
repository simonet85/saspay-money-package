<?php

namespace Simonet85\LaravelSasPay\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Simonet85\LaravelSasPay\Database\Factories\SasPayTransactionFactory;
use Simonet85\LaravelSasPay\Enums\TransactionKind;
use Simonet85\LaravelSasPay\Enums\TransactionStatus;

/**
 * @property int $id
 * @property string $provider_id
 * @property TransactionKind $kind
 * @property TransactionStatus $status
 * @property string|null $provider_status
 * @property string $amount
 * @property string|null $fee
 * @property string $currency
 * @property bool $requires_verification
 */
class SasPayTransaction extends Model
{
    use HasFactory;

    protected $table = 'saspay_transactions';

    protected $guarded = [];

    protected $casts = [
        'kind' => TransactionKind::class,
        'status' => TransactionStatus::class,
        'amount' => 'decimal:4',
        'fee' => 'decimal:4',
        'metadata' => 'array',
        'payload' => 'array',
        'response' => 'array',
        'requires_verification' => 'boolean',
        'verified_at' => 'datetime',
        'paid_at' => 'datetime',
        'failed_at' => 'datetime',
        'last_checked_at' => 'datetime',
    ];

    public function getConnectionName(): ?string
    {
        $connection = config('saspay.database.connection');

        return $connection ?: parent::getConnectionName();
    }

    protected static function newFactory(): SasPayTransactionFactory
    {
        return SasPayTransactionFactory::new();
    }

    public function payable(): MorphTo
    {
        return $this->morphTo();
    }

    public function statusValue(): TransactionStatus
    {
        return $this->status instanceof TransactionStatus
            ? $this->status
            : TransactionStatus::from((string) $this->status);
    }

    public function isPaid(): bool
    {
        return $this->statusValue() === TransactionStatus::Paid;
    }

    public function isFinal(): bool
    {
        return $this->statusValue()->isFinal();
    }

    /**
     * Move the local status forward when the transition is allowed.
     * Returns true only when the status actually changed.
     *
     * @param  array<string, mixed>  $attributes
     */
    public function transitionTo(TransactionStatus $status, array $attributes = []): bool
    {
        $current = $this->statusValue();

        if (! $current->canTransitionTo($status)) {
            return false;
        }

        $this->forceFill(array_merge($attributes, ['status' => $status]))->save();

        return $current !== $status;
    }

    /**
     * Compare a decimal string from the API with the locally stored amount.
     * Never uses a plain float comparison for money.
     */
    public function amountMatches(string|int|float|null $amount): bool
    {
        if ($amount === null || $amount === '') {
            return true;
        }

        if (! is_numeric($amount)) {
            return false;
        }

        if (function_exists('bccomp')) {
            return bccomp((string) $this->amount, (string) $amount, 4) === 0;
        }

        return abs((float) $this->amount - (float) $amount) < 0.00005;
    }

    public function scopeOpen(Builder $query): Builder
    {
        return $query->whereIn('status', TransactionStatus::openValues());
    }

    public function scopePaid(Builder $query): Builder
    {
        return $query->where('status', TransactionStatus::Paid->value);
    }

    public function scopeForPayable(Builder $query, Model $payable): Builder
    {
        return $query
            ->where('payable_type', $payable->getMorphClass())
            ->where('payable_id', $payable->getKey());
    }
}
