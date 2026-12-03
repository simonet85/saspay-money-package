<?php

namespace Simonet85\LaravelSasPay\Console;

use Illuminate\Console\Command;
use Simonet85\LaravelSasPay\SasPayService;
use Throwable;

class TestPaymentCommand extends Command
{
    protected $signature = 'saspay:test-payment
        {--amount=1000.00 : Amount as a decimal string}
        {--currency=XOF : Currency code}
        {--country=BJ : ISO country code}
        {--network=mtn_bj : Network code}
        {--phone=+2290197234560 : Test phone number (last digit drives the sandbox outcome)}
        {--force : Allow running against the live base URL}';

    protected $description = 'Create a softpay payment (sandbox by default) to validate the integration.';

    public function handle(SasPayService $service): int
    {
        if (config('saspay.environment') === 'live' && ! $this->option('force')) {
            $this->error('Refusing to create a real payment on the live environment. Use --force to override.');

            return self::FAILURE;
        }

        $payload = [
            'amount' => (string) $this->option('amount'),
            'currency' => (string) $this->option('currency'),
            'country' => (string) $this->option('country'),
            'network' => (string) $this->option('network'),
            'description' => 'SasPay test payment',
            'customer' => [
                'email' => 'test@example.com',
                'first_name' => 'Test',
                'last_name' => 'Customer',
                'phone' => (string) $this->option('phone'),
            ],
        ];

        try {
            $payment = $service->softpay($payload);
        } catch (Throwable $exception) {
            $this->error($exception->getMessage());

            return self::FAILURE;
        }

        $this->info('Payment created: '.($payment['id'] ?? 'unknown'));
        $this->line('Status: '.($payment['status'] ?? 'unknown'));

        if (! empty($payment['checkout_url'])) {
            $this->warn('The customer must be redirected to: '.$payment['checkout_url']);
        } else {
            $this->line('The request was pushed to the customer phone.');
        }

        if (! empty($payment['id'])) {
            try {
                $verification = $service->verifyPayment((string) $payment['id']);
                $this->line('Verification status: '.($verification['status'] ?? 'unknown'));
            } catch (Throwable $exception) {
                $this->warn('Verification failed: '.$exception->getMessage());
            }
        }

        return self::SUCCESS;
    }
}
