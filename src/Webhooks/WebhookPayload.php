<?php

namespace Simonet85\LaravelSasPay\Webhooks;

final class WebhookPayload
{
    /**
     * @param  array<string, mixed>  $data
     */
    public function __construct(
        public readonly string $event,
        public readonly array $data,
    ) {
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    public static function fromArray(array $payload): self
    {
        return new self(
            (string) ($payload['event'] ?? ''),
            is_array($payload['data'] ?? null) ? $payload['data'] : [],
        );
    }

    public function isTransactionEvent(): bool
    {
        return str_starts_with($this->event, 'transaction.');
    }

    public function providerId(): ?string
    {
        foreach (['id', 'payment_id', 'transaction_id', 'payout_id', 'settlement_id'] as $key) {
            $value = $this->data[$key] ?? null;

            if (is_string($value) && $value !== '') {
                return $value;
            }
        }

        return null;
    }

    public function status(): ?string
    {
        return $this->scalar('status');
    }

    public function amount(): ?string
    {
        return $this->scalar('amount') ?? $this->scalar('requested_amount');
    }

    public function currency(): ?string
    {
        return $this->scalar('currency');
    }

    public function type(): ?string
    {
        return $this->scalar('type') ?? $this->scalar('transaction_type');
    }

    private function scalar(string $key): ?string
    {
        $value = $this->data[$key] ?? null;

        return is_scalar($value) ? (string) $value : null;
    }
}
