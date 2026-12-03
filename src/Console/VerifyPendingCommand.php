<?php

namespace Simonet85\LaravelSasPay\Console;

use Illuminate\Console\Command;
use Simonet85\LaravelSasPay\Enums\TransactionKind;
use Simonet85\LaravelSasPay\Enums\TransactionStatus;
use Simonet85\LaravelSasPay\Events\SasPayPaymentFailed;
use Simonet85\LaravelSasPay\Events\SasPayPaymentSucceeded;
use Simonet85\LaravelSasPay\Models\SasPayTransaction;
use Simonet85\LaravelSasPay\SasPayService;
use Throwable;

class VerifyPendingCommand extends Command
{
    protected $signature = 'saspay:verify-pending {--limit=50} {--id=}';

    protected $description = 'Re-verify open SasPay transactions with the API and apply the final status.';

    public function handle(SasPayService $service): int
    {
        $query = SasPayTransaction::query()->open()->orderBy('id');

        if (is_string($this->option('id')) && $this->option('id') !== '') {
            $query->where('provider_id', $this->option('id'));
        }

        $transactions = $query->limit(max(1, (int) $this->option('limit')))->get();

        if ($transactions->isEmpty()) {
            $this->info('No open SasPay transactions.');

            return self::SUCCESS;
        }

        $failures = 0;

        foreach ($transactions as $transaction) {
            try {
                $data = $transaction->kind === TransactionKind::Payout
                    ? $service->verifyPayout($transaction->provider_id)
                    : $service->verifyPayment($transaction->provider_id);
            } catch (Throwable $exception) {
                $failures++;
                $this->warn($transaction->provider_id.': '.$exception->getMessage());

                continue;
            }

            $status = TransactionStatus::fromApi($data['status'] ?? null);

            $attributes = [
                'provider_status' => $data['status'] ?? null,
                'last_checked_at' => now(),
            ];

            if ($status === TransactionStatus::Paid) {
                $attributes['paid_at'] = now();

                if ($transaction->requires_verification) {
                    $attributes['verified_at'] = now();
                }
            }

            if ($status === TransactionStatus::Failed) {
                $attributes['failed_at'] = now();
            }

            $changed = $transaction->transitionTo($status, $attributes);

            $this->line(sprintf(
                '%s %s -> %s%s',
                $transaction->provider_id,
                $transaction->statusValue()->value,
                $status->value,
                $changed ? '' : ' (unchanged)',
            ));

            if (! $changed) {
                continue;
            }

            $fresh = $transaction->fresh();

            if (! $fresh instanceof SasPayTransaction) {
                continue;
            }

            match ($status) {
                TransactionStatus::Paid => event(new SasPayPaymentSucceeded($fresh, $data)),
                TransactionStatus::Failed,
                TransactionStatus::Cancelled,
                TransactionStatus::Expired => event(new SasPayPaymentFailed($fresh, $data)),
                default => null,
            };
        }

        return $failures === 0 ? self::SUCCESS : self::FAILURE;
    }
}
