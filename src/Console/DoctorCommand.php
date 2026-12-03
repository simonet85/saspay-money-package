<?php

namespace Simonet85\LaravelSasPay\Console;

use Illuminate\Console\Command;
use Simonet85\LaravelSasPay\SasPayService;
use Throwable;

class DoctorCommand extends Command
{
    protected $signature = 'saspay:doctor';

    protected $description = 'Check the SasPay configuration and API connectivity.';

    public function handle(SasPayService $service): int
    {
        $ok = true;

        $environment = (string) config('saspay.environment');
        $apiKey = (string) config('saspay.api_key');
        $secret = (string) config('saspay.webhook_secret');

        $this->line('Environment: '.$environment);
        $this->line('Base URL:    '.$service->client()->baseUrl());

        if ($apiKey === '') {
            $this->error('SASPAY_API_KEY is missing.');
            $ok = false;
        } else {
            $this->info('API key:     '.$this->mask($apiKey));

            $looksSandbox = str_starts_with($apiKey, 'sk_test_');

            if ($environment === 'sandbox' && ! $looksSandbox) {
                $this->warn('The key does not look like sk_test_ while the sandbox URL is used (the URL decides the environment).');
            }

            if ($environment === 'live' && $looksSandbox) {
                $this->warn('An sk_test_ key is configured against the LIVE base URL: real money can move.');
            }
        }

        if ($secret === '') {
            $this->warn('SASPAY_WEBHOOK_SECRET is missing: webhook deliveries will be rejected.');
        }

        try {
            $countries = $service->listCountries();
            $this->info('Public API:  OK ('.count($countries).' countries)');
        } catch (Throwable $exception) {
            $this->error('Public API:  '.$exception->getMessage());
            $ok = false;
        }

        try {
            $rates = $service->listMyRates();
            $this->info('Auth API:    OK ('.count($rates).' network rates)');
        } catch (Throwable $exception) {
            $this->error('Auth API:    '.$exception->getMessage());
            $ok = false;
        }

        return $ok ? self::SUCCESS : self::FAILURE;
    }

    protected function mask(string $key): string
    {
        if (strlen($key) <= 12) {
            return '********';
        }

        return substr($key, 0, 8).'...'.substr($key, -4);
    }
}
