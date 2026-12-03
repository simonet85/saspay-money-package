<?php

namespace Simonet85\LaravelSasPay;

use Simonet85\LaravelSasPay\Exceptions\WebhookVerificationException;
use Simonet85\LaravelSasPay\Support\Query;
use Simonet85\LaravelSasPay\Webhooks\WebhookSignatureVerifier;

/**
 * Thin, stateless wrapper around the SasPay API: one method per endpoint.
 *
 * Amounts are decimal strings ("2500.00"). Every money-moving call accepts an
 * optional Idempotency-Key; when omitted, one is generated per call.
 */
class SasPayService
{
    public function __construct(
        protected SasPayClient $client,
    ) {
    }

    public function client(): SasPayClient
    {
        return $this->client;
    }

    // ---------------------------------------------------------------------
    // Payments
    // ---------------------------------------------------------------------

    /**
     * POST /payments/softpay/
     *
     * @param  array<string, mixed>  $payload
     * @return array<int|string, mixed>
     */
    public function softpay(array $payload, ?string $idempotencyKey = null): array
    {
        return $this->client->postIdempotent('/payments/softpay/', $payload, $idempotencyKey);
    }

    /**
     * GET /payments/{payment_id}/verify/
     *
     * @return array<int|string, mixed>
     */
    public function verifyPayment(string $paymentId): array
    {
        return $this->client->get('/payments/'.$this->id($paymentId).'/verify/');
    }

    /**
     * POST /payments/{payment_id}/confirm-otp/
     *
     * @return array<int|string, mixed>
     */
    public function confirmOtp(string $paymentId, string $otp): array
    {
        return $this->client->post('/payments/'.$this->id($paymentId).'/confirm-otp/', ['otp' => $otp]);
    }

    /**
     * POST /payments/{payment_id}/retry/
     *
     * @param  array<string, mixed>  $payload
     * @return array<int|string, mixed>
     */
    public function retryPayment(string $paymentId, array $payload = [], ?string $idempotencyKey = null): array
    {
        return $this->client->postIdempotent('/payments/'.$this->id($paymentId).'/retry/', $payload, $idempotencyKey);
    }

    // ---------------------------------------------------------------------
    // Checkout sessions (hosted payment page)
    // ---------------------------------------------------------------------

    /**
     * POST /checkout-sessions/
     *
     * @param  array<string, mixed>  $payload
     * @return array<int|string, mixed>
     */
    public function createCheckoutSession(array $payload): array
    {
        return $this->client->post('/checkout-sessions/', $payload);
    }

    /**
     * GET /checkout-sessions/
     *
     * @param  array<string, mixed>  $filters
     * @return array<int|string, mixed>
     */
    public function listCheckoutSessions(array $filters = []): array
    {
        return $this->client->get('/checkout-sessions/', Query::clean($filters));
    }

    /**
     * GET /checkout-sessions/{id}/
     *
     * @return array<int|string, mixed>
     */
    public function getCheckoutSession(string $id): array
    {
        return $this->client->get('/checkout-sessions/'.$this->id($id).'/');
    }

    /**
     * GET /checkout-sessions/{id}/status/
     *
     * @return array<int|string, mixed>
     */
    public function getCheckoutSessionStatus(string $id): array
    {
        return $this->client->get('/checkout-sessions/'.$this->id($id).'/status/');
    }

    /**
     * POST /checkout-sessions/{id}/cancel/
     *
     * @return array<int|string, mixed>
     */
    public function cancelCheckoutSession(string $id): array
    {
        return $this->client->post('/checkout-sessions/'.$this->id($id).'/cancel/', []);
    }

    // ---------------------------------------------------------------------
    // Payouts
    // ---------------------------------------------------------------------

    /**
     * POST /payouts/initialize/ — requires a whitelisted server IP for API-key calls.
     *
     * @param  array<string, mixed>  $payload
     * @return array<int|string, mixed>
     */
    public function initializePayout(array $payload, ?string $idempotencyKey = null): array
    {
        return $this->client->postIdempotent('/payouts/initialize/', $payload, $idempotencyKey);
    }

    /**
     * GET /payouts/{payout_id}/verify/
     *
     * @return array<int|string, mixed>
     */
    public function verifyPayout(string $payoutId): array
    {
        return $this->client->get('/payouts/'.$this->id($payoutId).'/verify/');
    }

    // ---------------------------------------------------------------------
    // Transactions
    // ---------------------------------------------------------------------

    /**
     * GET /transactions/ — cursor pagination.
     *
     * @param  array<string, mixed>  $filters
     * @return array<int|string, mixed>
     */
    public function listTransactions(array $filters = []): array
    {
        return $this->client->get('/transactions/', Query::clean($filters));
    }

    /**
     * GET /transactions/{id}/
     *
     * @return array<int|string, mixed>
     */
    public function getTransaction(string $id): array
    {
        return $this->client->get('/transactions/'.$this->id($id).'/');
    }

    /**
     * GET /transactions/export/ — CSV body.
     *
     * @param  array<string, mixed>  $filters
     */
    public function exportTransactions(array $filters = []): string
    {
        return $this->client->raw('/transactions/export/', Query::clean($filters), 'text/csv');
    }

    /**
     * GET /transactions/{id}/invoice/ — PDF body.
     */
    public function getTransactionInvoice(string $id): string
    {
        return $this->client->raw('/transactions/'.$this->id($id).'/invoice/', [], 'application/pdf');
    }

    // ---------------------------------------------------------------------
    // Payment links
    // ---------------------------------------------------------------------

    /**
     * @param  array<string, mixed>  $filters
     * @return array<int|string, mixed>
     */
    public function listPaymentLinks(array $filters = []): array
    {
        return $this->client->get('/payment-links/', Query::clean($filters));
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array<int|string, mixed>
     */
    public function createPaymentLink(array $payload): array
    {
        return $this->client->post('/payment-links/', $payload);
    }

    /**
     * @return array<int|string, mixed>
     */
    public function getPaymentLink(string $id): array
    {
        return $this->client->get('/payment-links/'.$this->id($id).'/');
    }

    /**
     * PATCH /payment-links/{id}/ — partial update.
     *
     * @param  array<string, mixed>  $payload
     * @return array<int|string, mixed>
     */
    public function updatePaymentLink(string $id, array $payload): array
    {
        return $this->client->patch('/payment-links/'.$this->id($id).'/', $payload);
    }

    /**
     * PUT /payment-links/{id}/ — full replacement.
     *
     * @param  array<string, mixed>  $payload
     * @return array<int|string, mixed>
     */
    public function replacePaymentLink(string $id, array $payload): array
    {
        return $this->client->put('/payment-links/'.$this->id($id).'/', $payload);
    }

    /**
     * @return array<int|string, mixed>
     */
    public function deletePaymentLink(string $id): array
    {
        return $this->client->delete('/payment-links/'.$this->id($id).'/');
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return array<int|string, mixed>
     */
    public function listPaymentLinkTransactions(string $id, array $filters = []): array
    {
        return $this->client->get('/payment-links/'.$this->id($id).'/transactions/', Query::clean($filters));
    }

    // ---------------------------------------------------------------------
    // Wallet
    // ---------------------------------------------------------------------

    /**
     * @param  array<string, mixed>  $filters
     * @return array<int|string, mixed>
     */
    public function listBalances(array $filters = []): array
    {
        return $this->client->get('/merchant-balances/', Query::clean($filters));
    }

    /**
     * @return array<int|string, mixed>
     */
    public function getBalance(string $id): array
    {
        return $this->client->get('/merchant-balances/'.$this->id($id).'/');
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return array<int|string, mixed>
     */
    public function listExchangeRates(array $filters = []): array
    {
        return $this->client->get('/exchange-rates/', Query::clean($filters));
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return array<int|string, mixed>
     */
    public function listWalletTransfers(array $filters = []): array
    {
        return $this->client->get('/wallet-transfers/', Query::clean($filters));
    }

    /**
     * POST /wallet-transfers/
     *
     * @param  array<string, mixed>  $payload
     * @return array<int|string, mixed>
     */
    public function createWalletTransfer(array $payload, ?string $idempotencyKey = null): array
    {
        return $this->client->postIdempotent('/wallet-transfers/', $payload, $idempotencyKey);
    }

    /**
     * @return array<int|string, mixed>
     */
    public function getWalletTransfer(string $id): array
    {
        return $this->client->get('/wallet-transfers/'.$this->id($id).'/');
    }

    // ---------------------------------------------------------------------
    // Reference data
    // ---------------------------------------------------------------------

    /**
     * GET /countries/ — public, returns a bare array.
     *
     * @param  array<string, mixed>  $filters
     * @return array<int|string, mixed>
     */
    public function listCountries(array $filters = []): array
    {
        return $this->client->get('/countries/', Query::clean($filters));
    }

    /**
     * @return array<int|string, mixed>
     */
    public function getCountry(string $id): array
    {
        return $this->client->get('/countries/'.$this->id($id).'/');
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return array<int|string, mixed>
     */
    public function listNetworks(array $filters = []): array
    {
        return $this->client->get('/networks/', Query::clean($filters));
    }

    /**
     * @return array<int|string, mixed>
     */
    public function getNetwork(string $id): array
    {
        return $this->client->get('/networks/'.$this->id($id).'/');
    }

    /**
     * GET /pricing/my-rates/ — resolved rates per network, bare array.
     *
     * @param  array<string, mixed>  $filters
     * @return array<int|string, mixed>
     */
    public function listMyRates(array $filters = []): array
    {
        return $this->client->get('/pricing/my-rates/', Query::clean($filters));
    }

    // ---------------------------------------------------------------------
    // Webhooks (read-only: creation and rotation are dashboard-only)
    // ---------------------------------------------------------------------

    /**
     * @param  array<string, mixed>  $filters
     * @return array<int|string, mixed>
     */
    public function listWebhooks(array $filters = []): array
    {
        return $this->client->get('/merchant-webhooks/', Query::clean($filters));
    }

    /**
     * @return array<int|string, mixed>
     */
    public function getWebhook(string $id): array
    {
        return $this->client->get('/merchant-webhooks/'.$this->id($id).'/');
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return array<int|string, mixed>
     */
    public function listWebhookSubscriptions(array $filters = []): array
    {
        return $this->client->get('/merchant-webhook-subscriptions/', Query::clean($filters));
    }

    /**
     * @return array<int|string, mixed>
     */
    public function getWebhookSubscription(string $id): array
    {
        return $this->client->get('/merchant-webhook-subscriptions/'.$this->id($id).'/');
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return array<int|string, mixed>
     */
    public function listWebhookLogs(array $filters = []): array
    {
        return $this->client->get('/webhook-logs/', Query::clean($filters));
    }

    /**
     * @return array<int|string, mixed>
     */
    public function getWebhookLog(string $id): array
    {
        return $this->client->get('/webhook-logs/'.$this->id($id).'/');
    }

    // ---------------------------------------------------------------------
    // Routing observability
    // ---------------------------------------------------------------------

    /**
     * @param  array<string, mixed>  $filters
     * @return array<int|string, mixed>
     */
    public function listTransactionAttempts(array $filters = []): array
    {
        return $this->client->get('/transaction-attempts/', Query::clean($filters));
    }

    /**
     * @return array<int|string, mixed>
     */
    public function getTransactionAttempt(string $id): array
    {
        return $this->client->get('/transaction-attempts/'.$this->id($id).'/');
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return array<int|string, mixed>
     */
    public function listTransactionStatusLogs(array $filters = []): array
    {
        return $this->client->get('/transaction-status-logs/', Query::clean($filters));
    }

    /**
     * @return array<int|string, mixed>
     */
    public function getTransactionStatusLog(string $id): array
    {
        return $this->client->get('/transaction-status-logs/'.$this->id($id).'/');
    }

    // ---------------------------------------------------------------------
    // Webhook signature helper
    // ---------------------------------------------------------------------

    /**
     * Verify a webhook signature against the configured secret and tolerance.
     */
    public function verifyWebhookSignature(string $rawBody, string $signature, string $timestamp): bool
    {
        try {
            (new WebhookSignatureVerifier(
                secret: (string) config('saspay.webhook_secret'),
                toleranceSeconds: (int) config('saspay.webhook.tolerance_seconds', 300),
            ))->verify($rawBody, $signature, $timestamp);

            return true;
        } catch (WebhookVerificationException) {
            return false;
        }
    }

    /**
     * Escape a path identifier. Ids are UUIDs today; escaping keeps callers safe
     * if a non-UUID identifier is ever introduced.
     */
    protected function id(string $id): string
    {
        return rawurlencode($id);
    }
}
