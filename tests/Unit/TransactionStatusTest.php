<?php

namespace Simonet85\LaravelSasPay\Tests\Unit;

use PHPUnit\Framework\TestCase;
use Simonet85\LaravelSasPay\Enums\TransactionKind;
use Simonet85\LaravelSasPay\Enums\TransactionStatus;

class TransactionStatusTest extends TestCase
{
    public function test_from_api_maps_success_spellings_to_paid(): void
    {
        foreach (['success', 'SUCCESS', 'completed', 'paid', ' success '] as $status) {
            $this->assertSame(TransactionStatus::Paid, TransactionStatus::fromApi($status));
        }
    }

    public function test_from_api_maps_failures(): void
    {
        foreach (['failure', 'failed', 'declined', 'error'] as $status) {
            $this->assertSame(TransactionStatus::Failed, TransactionStatus::fromApi($status));
        }
    }

    public function test_from_api_defaults_unknown_or_missing_to_pending(): void
    {
        $this->assertSame(TransactionStatus::Pending, TransactionStatus::fromApi(null));
        $this->assertSame(TransactionStatus::Pending, TransactionStatus::fromApi(''));
        $this->assertSame(TransactionStatus::Pending, TransactionStatus::fromApi('something_new'));
    }

    public function test_pending_and_processing_are_open(): void
    {
        $this->assertTrue(TransactionStatus::Pending->isOpen());
        $this->assertTrue(TransactionStatus::Processing->isOpen());
        $this->assertFalse(TransactionStatus::Paid->isFinal() === false);
    }

    public function test_final_statuses(): void
    {
        foreach ([TransactionStatus::Paid, TransactionStatus::Failed, TransactionStatus::Cancelled, TransactionStatus::Expired, TransactionStatus::Refunded] as $status) {
            $this->assertTrue($status->isFinal(), $status->value.' must be final');
        }
    }

    public function test_pending_can_move_to_processing_paid_or_failed(): void
    {
        $this->assertTrue(TransactionStatus::Pending->canTransitionTo(TransactionStatus::Processing));
        $this->assertTrue(TransactionStatus::Pending->canTransitionTo(TransactionStatus::Paid));
        $this->assertTrue(TransactionStatus::Pending->canTransitionTo(TransactionStatus::Failed));
        $this->assertFalse(TransactionStatus::Pending->canTransitionTo(TransactionStatus::Refunded));
    }

    public function test_paid_only_moves_to_refunded(): void
    {
        $this->assertTrue(TransactionStatus::Paid->canTransitionTo(TransactionStatus::Refunded));
        $this->assertFalse(TransactionStatus::Paid->canTransitionTo(TransactionStatus::Pending));
        $this->assertFalse(TransactionStatus::Paid->canTransitionTo(TransactionStatus::Failed));
    }

    public function test_a_final_failed_status_never_moves_to_paid(): void
    {
        $this->assertFalse(TransactionStatus::Failed->canTransitionTo(TransactionStatus::Paid));
        $this->assertFalse(TransactionStatus::Expired->canTransitionTo(TransactionStatus::Paid));
    }

    public function test_open_values_lists_pending_and_processing(): void
    {
        $this->assertSame(['pending', 'processing'], TransactionStatus::openValues());
    }

    public function test_kind_inference(): void
    {
        $this->assertSame(TransactionKind::Payout, TransactionKind::fromApi('OUTBOUND'));
        $this->assertSame(TransactionKind::Payout, TransactionKind::fromApi('INBOUND', 'RETRAIT'));
        $this->assertSame(TransactionKind::Transfer, TransactionKind::fromApi('INBOUND', 'TRANSFERT'));
        $this->assertSame(TransactionKind::Payin, TransactionKind::fromApi('INBOUND', 'DEPOT'));
        $this->assertSame(TransactionKind::Payin, TransactionKind::fromApi(null));
    }
}
