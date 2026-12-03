<?php

namespace Simonet85\LaravelSasPay\Tests;

use Orchestra\Testbench\TestCase as Orchestra;
use Simonet85\LaravelSasPay\Facades\SasPay;
use Simonet85\LaravelSasPay\SasPayServiceProvider;

abstract class TestCase extends Orchestra
{
    protected function getPackageProviders($app): array
    {
        return [SasPayServiceProvider::class];
    }

    protected function getPackageAliases($app): array
    {
        return ['SasPay' => SasPay::class];
    }

    protected function defineEnvironment($app): void
    {
        $config = $app['config'];

        $config->set('saspay.environment', 'sandbox');
        $config->set('saspay.base_url', 'https://saspay.test/api/v1');
        $config->set('saspay.api_key', 'sk_test_package_key');
        $config->set('saspay.webhook_secret', 'whsec_test_secret');
        $config->set('saspay.retry.times', 0);
        $config->set('saspay.retry.sleep_ms', 0);
        $config->set('saspay.retry.max_sleep_ms', 0);

        $config->set('cache.default', 'array');

        $config->set('database.default', 'testing');
        $config->set('database.connections.testing', [
            'driver' => 'sqlite',
            'database' => ':memory:',
            'prefix' => '',
            'foreign_key_constraints' => true,
        ]);
    }
}
