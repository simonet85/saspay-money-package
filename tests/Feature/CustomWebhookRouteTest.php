<?php

namespace Simonet85\LaravelSasPay\Tests\Feature;

use Illuminate\Support\Facades\Route;
use Simonet85\LaravelSasPay\Tests\TestCase;

class CustomWebhookRouteTest extends TestCase
{
    protected function defineEnvironment($app): void
    {
        parent::defineEnvironment($app);

        $app['config']->set('saspay.routes.prefix', 'webhooks');
        $app['config']->set('saspay.routes.path', 'saspay');
    }

    public function test_the_webhook_path_follows_the_prefix_and_path_config(): void
    {
        $route = Route::getRoutes()->getByName('saspay.webhook');

        $this->assertNotNull($route);
        $this->assertSame('webhooks/saspay', $route->uri());
    }
}
