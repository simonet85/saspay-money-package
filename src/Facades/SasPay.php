<?php

namespace Simonet85\LaravelSasPay\Facades;

use Illuminate\Support\Facades\Facade;

/**
 * @method static array softpay(array $payload, ?string $idempotencyKey = null)
 * @method static array verifyPayment(string $paymentId)
 * @method static array confirmOtp(string $paymentId, string $otp)
 * @method static array retryPayment(string $paymentId, array $payload = [], ?string $idempotencyKey = null)
 * @method static array createCheckoutSession(array $payload)
 * @method static array listCheckoutSessions(array $filters = [])
 * @method static array getCheckoutSession(string $id)
 * @method static array getCheckoutSessionStatus(string $id)
 * @method static array cancelCheckoutSession(string $id)
 * @method static array initializePayout(array $payload, ?string $idempotencyKey = null)
 * @method static array verifyPayout(string $payoutId)
 * @method static array listTransactions(array $filters = [])
 * @method static array getTransaction(string $id)
 * @method static string exportTransactions(array $filters = [])
 * @method static string getTransactionInvoice(string $id)
 * @method static array listPaymentLinks(array $filters = [])
 * @method static array createPaymentLink(array $payload)
 * @method static array getPaymentLink(string $id)
 * @method static array updatePaymentLink(string $id, array $payload)
 * @method static array replacePaymentLink(string $id, array $payload)
 * @method static array deletePaymentLink(string $id)
 * @method static array listPaymentLinkTransactions(string $id, array $filters = [])
 * @method static array listBalances(array $filters = [])
 * @method static array getBalance(string $id)
 * @method static array listExchangeRates(array $filters = [])
 * @method static array listWalletTransfers(array $filters = [])
 * @method static array createWalletTransfer(array $payload, ?string $idempotencyKey = null)
 * @method static array getWalletTransfer(string $id)
 * @method static array listCountries(array $filters = [])
 * @method static array getCountry(string $id)
 * @method static array listNetworks(array $filters = [])
 * @method static array getNetwork(string $id)
 * @method static array listMyRates(array $filters = [])
 * @method static array listWebhooks(array $filters = [])
 * @method static array getWebhook(string $id)
 * @method static array listWebhookSubscriptions(array $filters = [])
 * @method static array getWebhookSubscription(string $id)
 * @method static array listWebhookLogs(array $filters = [])
 * @method static array getWebhookLog(string $id)
 * @method static array listTransactionAttempts(array $filters = [])
 * @method static array getTransactionAttempt(string $id)
 * @method static array listTransactionStatusLogs(array $filters = [])
 * @method static array getTransactionStatusLog(string $id)
 * @method static bool verifyWebhookSignature(string $rawBody, string $signature, string $timestamp)
 *
 * @see \Simonet85\LaravelSasPay\SasPayService
 */
class SasPay extends Facade
{
    protected static function getFacadeAccessor(): string
    {
        return \Simonet85\LaravelSasPay\SasPayService::class;
    }
}
