<?php

use Illuminate\Support\Facades\Route;
use Simonet85\LaravelSasPay\Http\Controllers\WebhookController;

Route::post(trim((string) config('saspay.routes.path', 'webhook'), '/'), [WebhookController::class, 'handle'])
    ->middleware('throttle:'.config('saspay.routes.throttle', '120,1'))
    ->name('saspay.webhook');
