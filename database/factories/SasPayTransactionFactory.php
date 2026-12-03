<?php

namespace Simonet85\LaravelSasPay\Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;
use Simonet85\LaravelSasPay\Enums\TransactionKind;
use Simonet85\LaravelSasPay\Enums\TransactionStatus;
use Simonet85\LaravelSasPay\Models\SasPayTransaction;

/**
 * @extends Factory<SasPayTransaction>
 */
class SasPayTransactionFactory extends Factory
{
    protected $model = SasPayTransaction::class;

    public function definition(): array
    {
        return [
            'provider_id' => (string) Str::uuid(),
            'kind' => TransactionKind::Payin,
            'status' => TransactionStatus::Pending,
            'amount' => $this->faker->numberBetween(100, 100000).'.00',
            'currency' => 'XOF',
            'country' => 'BJ',
            'method' => 'mtn_bj',
            'customer_name' => $this->faker->name(),
            'customer_email' => $this->faker->safeEmail(),
            'customer_phone' => '+22997'.$this->faker->numerify('######'),
            'metadata' => [],
            'requires_verification' => false,
        ];
    }

    public function paid(): static
    {
        return $this->state(fn () => [
            'status' => TransactionStatus::Paid,
            'paid_at' => now(),
        ]);
    }

    public function failed(): static
    {
        return $this->state(fn () => [
            'status' => TransactionStatus::Failed,
            'failed_at' => now(),
        ]);
    }

    public function processing(): static
    {
        return $this->state(fn () => ['status' => TransactionStatus::Processing]);
    }

    public function payout(): static
    {
        return $this->state(fn () => [
            'kind' => TransactionKind::Payout,
            'method' => 'mtn_cm',
            'country' => 'CM',
            'currency' => 'XAF',
        ]);
    }

    public function requiringVerification(): static
    {
        return $this->state(fn () => ['requires_verification' => true]);
    }
}
