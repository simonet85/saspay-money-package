<?php

namespace Simonet85\LaravelSasPay\Tests\Feature;

use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Simonet85\LaravelSasPay\SasPayService;
use Simonet85\LaravelSasPay\Tests\TestCase;

class SasPayServiceEndpointsTest extends TestCase
{
    private function assertEndpoint(string $method, string $url, callable $call): void
    {
        Http::fake(['*' => Http::response(['success' => true, 'data' => []])]);

        $call($this->app->make(SasPayService::class));

        Http::assertSent(fn (Request $request) => $request->method() === $method
            && $request->url() === 'https://saspay.test/api/v1'.$url);
    }

    public function test_payment_endpoints(): void
    {
        $this->assertEndpoint('POST', '/payments/softpay/', fn (SasPayService $s) => $s->softpay([]));
        $this->assertEndpoint('GET', '/payments/tx-1/verify/', fn (SasPayService $s) => $s->verifyPayment('tx-1'));
        $this->assertEndpoint('POST', '/payments/tx-1/confirm-otp/', fn (SasPayService $s) => $s->confirmOtp('tx-1', '123456'));
        $this->assertEndpoint('POST', '/payments/tx-1/retry/', fn (SasPayService $s) => $s->retryPayment('tx-1'));
    }

    public function test_checkout_session_endpoints(): void
    {
        $this->assertEndpoint('POST', '/checkout-sessions/', fn (SasPayService $s) => $s->createCheckoutSession([]));
        $this->assertEndpoint('GET', '/checkout-sessions/', fn (SasPayService $s) => $s->listCheckoutSessions());
        $this->assertEndpoint('GET', '/checkout-sessions/cs-1/', fn (SasPayService $s) => $s->getCheckoutSession('cs-1'));
        $this->assertEndpoint('GET', '/checkout-sessions/cs-1/status/', fn (SasPayService $s) => $s->getCheckoutSessionStatus('cs-1'));
        $this->assertEndpoint('POST', '/checkout-sessions/cs-1/cancel/', fn (SasPayService $s) => $s->cancelCheckoutSession('cs-1'));
    }

    public function test_payout_and_transaction_endpoints(): void
    {
        $this->assertEndpoint('POST', '/payouts/initialize/', fn (SasPayService $s) => $s->initializePayout([]));
        $this->assertEndpoint('GET', '/payouts/po-1/verify/', fn (SasPayService $s) => $s->verifyPayout('po-1'));
        $this->assertEndpoint('GET', '/transactions/', fn (SasPayService $s) => $s->listTransactions());
        $this->assertEndpoint('GET', '/transactions/tx-1/', fn (SasPayService $s) => $s->getTransaction('tx-1'));
        $this->assertEndpoint('GET', '/transactions/export/', fn (SasPayService $s) => $s->exportTransactions());
        $this->assertEndpoint('GET', '/transactions/tx-1/invoice/', fn (SasPayService $s) => $s->getTransactionInvoice('tx-1'));
    }

    public function test_payment_link_endpoints(): void
    {
        $this->assertEndpoint('GET', '/payment-links/', fn (SasPayService $s) => $s->listPaymentLinks());
        $this->assertEndpoint('POST', '/payment-links/', fn (SasPayService $s) => $s->createPaymentLink([]));
        $this->assertEndpoint('GET', '/payment-links/link-1/', fn (SasPayService $s) => $s->getPaymentLink('link-1'));
        $this->assertEndpoint('PATCH', '/payment-links/link-1/', fn (SasPayService $s) => $s->updatePaymentLink('link-1', []));
        $this->assertEndpoint('PUT', '/payment-links/link-1/', fn (SasPayService $s) => $s->replacePaymentLink('link-1', []));
        $this->assertEndpoint('DELETE', '/payment-links/link-1/', fn (SasPayService $s) => $s->deletePaymentLink('link-1'));
        $this->assertEndpoint('GET', '/payment-links/link-1/transactions/', fn (SasPayService $s) => $s->listPaymentLinkTransactions('link-1'));
    }

    public function test_wallet_endpoints(): void
    {
        $this->assertEndpoint('GET', '/merchant-balances/', fn (SasPayService $s) => $s->listBalances());
        $this->assertEndpoint('GET', '/merchant-balances/bal-1/', fn (SasPayService $s) => $s->getBalance('bal-1'));
        $this->assertEndpoint('GET', '/exchange-rates/', fn (SasPayService $s) => $s->listExchangeRates());
        $this->assertEndpoint('GET', '/wallet-transfers/', fn (SasPayService $s) => $s->listWalletTransfers());
        $this->assertEndpoint('POST', '/wallet-transfers/', fn (SasPayService $s) => $s->createWalletTransfer([]));
        $this->assertEndpoint('GET', '/wallet-transfers/wt-1/', fn (SasPayService $s) => $s->getWalletTransfer('wt-1'));
    }

    public function test_reference_data_endpoints(): void
    {
        $this->assertEndpoint('GET', '/countries/', fn (SasPayService $s) => $s->listCountries());
        $this->assertEndpoint('GET', '/countries/BJ/', fn (SasPayService $s) => $s->getCountry('BJ'));
        $this->assertEndpoint('GET', '/networks/', fn (SasPayService $s) => $s->listNetworks());
        $this->assertEndpoint('GET', '/networks/mtn_bj/', fn (SasPayService $s) => $s->getNetwork('mtn_bj'));
        $this->assertEndpoint('GET', '/pricing/my-rates/', fn (SasPayService $s) => $s->listMyRates());
    }

    public function test_webhook_and_observability_endpoints(): void
    {
        $this->assertEndpoint('GET', '/merchant-webhooks/', fn (SasPayService $s) => $s->listWebhooks());
        $this->assertEndpoint('GET', '/merchant-webhooks/wh-1/', fn (SasPayService $s) => $s->getWebhook('wh-1'));
        $this->assertEndpoint('GET', '/merchant-webhook-subscriptions/', fn (SasPayService $s) => $s->listWebhookSubscriptions());
        $this->assertEndpoint('GET', '/merchant-webhook-subscriptions/sub-1/', fn (SasPayService $s) => $s->getWebhookSubscription('sub-1'));
        $this->assertEndpoint('GET', '/webhook-logs/', fn (SasPayService $s) => $s->listWebhookLogs());
        $this->assertEndpoint('GET', '/webhook-logs/log-1/', fn (SasPayService $s) => $s->getWebhookLog('log-1'));
        $this->assertEndpoint('GET', '/transaction-attempts/', fn (SasPayService $s) => $s->listTransactionAttempts());
        $this->assertEndpoint('GET', '/transaction-attempts/att-1/', fn (SasPayService $s) => $s->getTransactionAttempt('att-1'));
        $this->assertEndpoint('GET', '/transaction-status-logs/', fn (SasPayService $s) => $s->listTransactionStatusLogs());
        $this->assertEndpoint('GET', '/transaction-status-logs/sl-1/', fn (SasPayService $s) => $s->getTransactionStatusLog('sl-1'));
    }
}
