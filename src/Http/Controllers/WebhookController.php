<?php

namespace Simonet85\LaravelSasPay\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Simonet85\LaravelSasPay\Enums\TransactionStatus;
use Simonet85\LaravelSasPay\Events\SasPayPaymentFailed;
use Simonet85\LaravelSasPay\Events\SasPayPaymentRequiresVerification;
use Simonet85\LaravelSasPay\Events\SasPayPaymentSucceeded;
use Simonet85\LaravelSasPay\Events\SasPayWebhookReceived;
use Simonet85\LaravelSasPay\Exceptions\WebhookVerificationException;
use Simonet85\LaravelSasPay\Models\SasPayTransaction;
use Simonet85\LaravelSasPay\Webhooks\WebhookPayload;
use Simonet85\LaravelSasPay\Webhooks\WebhookSignatureVerifier;

class WebhookController extends Controller
{
    /**
     * POST {prefix}/webhook
     *
     * Order matters: verify the signature on the raw body before decoding or
     * trusting anything. The handler never calls the SasPay API and answers
     * quickly; delivery retries are harmless thanks to dedupe + transitions.
     */
    public function handle(Request $request, WebhookSignatureVerifier $verifier): JsonResponse
    {
        $rawBody = $request->getContent();
        $signature = (string) $request->header('X-Webhook-Signature', '');
        $timestamp = (string) $request->header('X-Webhook-Timestamp', '');

        try {
            $verifier->verify($rawBody, $signature, $timestamp);
        } catch (WebhookVerificationException $exception) {
            Log::warning('SasPay webhook rejected', [
                'reason' => $exception->getMessage(),
                'ip' => $request->ip(),
            ]);

            return $this->error($exception->getMessage(), $exception->httpStatus());
        }

        $decoded = json_decode($rawBody, true);

        if (! is_array($decoded) || ! isset($decoded['event']) || ! is_string($decoded['event'])) {
            return $this->error('Invalid webhook payload.', 400);
        }

        $payload = WebhookPayload::fromArray($decoded);

        if (! Cache::add(
            'saspay:webhook:'.sha1($rawBody),
            true,
            (int) config('saspay.webhook.dedupe_seconds', 600),
        )) {
            return $this->ok('Duplicate delivery ignored.', 200);
        }

        event(new SasPayWebhookReceived($payload->event, $payload->data));

        if (! $payload->isTransactionEvent()) {
            return $this->ok('Webhook accepted.', 200);
        }

        $providerId = $payload->providerId();

        if ($providerId === null) {
            return $this->ok('Webhook accepted (no transaction id).', 202);
        }

        $transaction = SasPayTransaction::query()
            ->where('provider_id', $providerId)
            ->first();

        if (! $transaction instanceof SasPayTransaction) {
            Log::info('SasPay webhook for an unknown transaction', [
                'event' => $payload->event,
                'provider_id' => $providerId,
            ]);

            return $this->ok('Webhook accepted (unknown transaction).', 202);
        }

        $this->apply($transaction, $payload);

        return $this->ok('Webhook processed.', 200);
    }

    protected function apply(SasPayTransaction $transaction, WebhookPayload $payload): void
    {
        $status = TransactionStatus::fromApi($payload->status());

        if ($status === TransactionStatus::Paid && ! $transaction->amountMatches($payload->amount())) {
            Log::error('SasPay webhook amount mismatch: payment not credited', [
                'provider_id' => $transaction->provider_id,
                'expected' => (string) $transaction->amount,
                'received' => $payload->amount(),
                'currency' => $payload->currency(),
            ]);

            return;
        }

        $requiresVerification = (bool) $transaction->requires_verification
            || (bool) config('saspay.webhook.require_verification', false);

        if ($status === TransactionStatus::Paid && $requiresVerification && $transaction->verified_at === null) {
            $changed = $this->transition($transaction, TransactionStatus::Processing, [
                'provider_status' => $payload->status(),
                'last_checked_at' => now(),
            ]);

            if ($changed) {
                event(new SasPayPaymentRequiresVerification($transaction->fresh(), $payload->data));
            }

            return;
        }

        $attributes = [
            'provider_status' => $payload->status(),
            'last_checked_at' => now(),
        ];

        if ($status === TransactionStatus::Paid) {
            $attributes['paid_at'] = now();

            if ($requiresVerification) {
                $attributes['verified_at'] = now();
            }
        }

        if ($status === TransactionStatus::Failed) {
            $attributes['failed_at'] = now();
        }

        if (! $this->transition($transaction, $status, $attributes)) {
            return;
        }

        $fresh = $transaction->fresh();

        if (! $fresh instanceof SasPayTransaction) {
            return;
        }

        match ($fresh->statusValue()) {
            TransactionStatus::Paid => event(new SasPayPaymentSucceeded($fresh, $payload->data)),
            TransactionStatus::Failed,
            TransactionStatus::Cancelled,
            TransactionStatus::Expired => event(new SasPayPaymentFailed($fresh, $payload->data)),
            default => null,
        };
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    protected function transition(SasPayTransaction $transaction, TransactionStatus $status, array $attributes = []): bool
    {
        return DB::transaction(function () use ($transaction, $status, $attributes) {
            /** @var SasPayTransaction|null $locked */
            $locked = SasPayTransaction::query()
                ->whereKey($transaction->getKey())
                ->lockForUpdate()
                ->first();

            if (! $locked instanceof SasPayTransaction) {
                return false;
            }

            $changed = $locked->transitionTo($status, $attributes);

            $transaction->setRawAttributes($locked->getAttributes(), true);

            return $changed;
        });
    }

    protected function ok(string $message, int $status = 200): JsonResponse
    {
        return response()->json([
            'status' => 'ok',
            'message' => $message,
            'timestamp' => now()->toIso8601String(),
        ], $status);
    }

    protected function error(string $message, int $status): JsonResponse
    {
        return response()->json([
            'status' => 'error',
            'message' => $message,
            'timestamp' => now()->toIso8601String(),
        ], $status);
    }
}
