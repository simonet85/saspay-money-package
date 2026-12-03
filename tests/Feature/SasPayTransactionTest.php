<?php

namespace Simonet85\LaravelSasPay\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Simonet85\LaravelSasPay\Enums\TransactionKind;
use Simonet85\LaravelSasPay\Enums\TransactionStatus;
use Simonet85\LaravelSasPay\Models\SasPayTransaction;
use Simonet85\LaravelSasPay\Tests\TestCase;

class SasPayTransactionTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_factory_persists_a_valid_pending_transaction(): void
    {
        $transaction = SasPayTransaction::factory()->create();

        $this->assertTrue($transaction->exists);
        $this->assertSame(TransactionStatus::Pending, $transaction->statusValue());
        $this->assertSame(TransactionKind::Payin, $transaction->kind);
        $this->assertSame('XOF', $transaction->currency);
    }

    public function test_transition_to_the_same_status_saves_attributes_but_reports_no_change(): void
    {
        $transaction = SasPayTransaction::factory()->create(['status' => TransactionStatus::Pending]);

        $changed = $transaction->transitionTo(TransactionStatus::Pending, [
            'provider_status' => 'pending',
            'last_checked_at' => now(),
        ]);

        $this->assertFalse($changed);
        $this->assertSame('pending', $transaction->fresh()->provider_status);
        $this->assertNotNull($transaction->fresh()->last_checked_at);
    }

    public function test_an_allowed_transition_updates_the_status(): void
    {
        $transaction = SasPayTransaction::factory()->create(['status' => TransactionStatus::Pending]);

        $changed = $transaction->transitionTo(TransactionStatus::Paid, ['paid_at' => now()]);

        $this->assertTrue($changed);
        $this->assertTrue($transaction->fresh()->isPaid());
        $this->assertNotNull($transaction->fresh()->paid_at);
    }

    public function test_an_illegal_transition_leaves_the_status_untouched(): void
    {
        $transaction = SasPayTransaction::factory()->paid()->create();

        $changed = $transaction->transitionTo(TransactionStatus::Pending);

        $this->assertFalse($changed);
        $this->assertSame(TransactionStatus::Paid, $transaction->fresh()->statusValue());
    }

    public function test_amount_matching_compares_decimals_not_floats(): void
    {
        $transaction = SasPayTransaction::factory()->create(['amount' => '2500.00']);

        $this->assertTrue($transaction->amountMatches('2500.00'));
        $this->assertTrue($transaction->amountMatches(2500));
        $this->assertTrue($transaction->amountMatches('2500'));
        $this->assertTrue($transaction->amountMatches('2500.0000'));
        $this->assertFalse($transaction->amountMatches('2500.01'));
        $this->assertFalse($transaction->amountMatches('not-a-number'));
        $this->assertTrue($transaction->amountMatches(null));
    }

    public function test_the_open_scope_only_returns_pending_and_processing(): void
    {
        SasPayTransaction::factory()->create(['status' => TransactionStatus::Pending]);
        SasPayTransaction::factory()->processing()->create();
        SasPayTransaction::factory()->paid()->create();
        SasPayTransaction::factory()->failed()->create();

        $this->assertSame(2, SasPayTransaction::query()->open()->count());
    }

    public function test_the_paid_scope_only_returns_paid_transactions(): void
    {
        SasPayTransaction::factory()->create();
        SasPayTransaction::factory()->paid()->create(['amount' => '10.00']);
        SasPayTransaction::factory()->paid()->create(['amount' => '20.00']);

        $this->assertSame(2, SasPayTransaction::query()->paid()->count());
    }

    public function test_the_for_payable_scope_matches_the_morph_columns(): void
    {
        $owner = SasPayTransaction::factory()->create();
        $attached = SasPayTransaction::factory()->create([
            'payable_type' => $owner->getMorphClass(),
            'payable_id' => $owner->getKey(),
        ]);
        SasPayTransaction::factory()->create();

        $this->assertTrue(
            SasPayTransaction::query()->forPayable($owner)->whereKey($attached->getKey())->exists(),
        );
    }

    public function test_the_payout_state_flips_the_kind(): void
    {
        $transaction = SasPayTransaction::factory()->payout()->create();

        $this->assertSame(TransactionKind::Payout, $transaction->fresh()->kind);
    }
}
