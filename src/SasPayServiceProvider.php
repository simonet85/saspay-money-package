<?php

namespace Simonet85\LaravelSasPay;

use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;
use Simonet85\LaravelSasPay\Console\DoctorCommand;
use Simonet85\LaravelSasPay\Console\TestPaymentCommand;
use Simonet85\LaravelSasPay\Console\VerifyPendingCommand;
use Simonet85\LaravelSasPay\Webhooks\WebhookSignatureVerifier;

class SasPayServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__.'/../config/saspay.php', 'saspay');

        $this->app->singleton(SasPayClient::class, function ($app) {
            $config = $app['config']['saspay'];

            $baseUrl = $config['base_url']
                ?: ($config['base_urls'][$config['environment']] ?? $config['base_urls']['sandbox']);

            return new SasPayClient(
                baseUrl: (string) $baseUrl,
                apiKey: (string) ($config['api_key'] ?? ''),
                timeout: (int) ($config['timeout'] ?? 30),
                verifySsl: (bool) ($config['verify_ssl'] ?? true),
                retries: (int) ($config['retry']['times'] ?? 2),
                retrySleepMs: (int) ($config['retry']['sleep_ms'] ?? 200),
                maxRetrySleepMs: (int) ($config['retry']['max_sleep_ms'] ?? 2000),
            );
        });

        $this->app->singleton(SasPayService::class, function ($app) {
            return new SasPayService($app->make(SasPayClient::class));
        });

        $this->app->alias(SasPayService::class, 'saspay');

        $this->app->singleton(WebhookSignatureVerifier::class, function ($app) {
            return new WebhookSignatureVerifier(
                secret: (string) $app['config']->get('saspay.webhook_secret', ''),
                toleranceSeconds: (int) $app['config']->get('saspay.webhook.tolerance_seconds', 300),
            );
        });
    }

    public function boot(): void
    {
        $this->publishes([
            __DIR__.'/../config/saspay.php' => config_path('saspay.php'),
        ], 'saspay-config');

        $this->publishes([
            __DIR__.'/../database/migrations/create_saspay_transactions_table.php'
                => database_path('migrations/'.date('Y_m_d_His').'_create_saspay_transactions_table.php'),
        ], 'saspay-migrations');

        // The migration guards against an existing table, so publishing it and
        // loading the package copy cannot run the schema twice.
        $this->loadMigrationsFrom(__DIR__.'/../database/migrations');

        if (config('saspay.routes.enabled', true) && ! $this->app->routesAreCached()) {
            Route::middleware(config('saspay.routes.middleware', ['api']))
                ->prefix(trim((string) config('saspay.routes.prefix', 'api/saspay'), '/'))
                ->group(__DIR__.'/../routes/webhooks.php');
        }

        if ($this->app->runningInConsole()) {
            $this->commands([
                DoctorCommand::class,
                VerifyPendingCommand::class,
                TestPaymentCommand::class,
            ]);
        }
    }
}
