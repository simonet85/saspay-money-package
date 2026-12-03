<?php

use Illuminate\Support\Facades\Route;
use Simonet85\LaravelSasPay\Http\Controllers\WebhookController;

Route::post('webhook', [WebhookController::class, 'handle'])
    ->middleware('throttle:'.config('saspay.routes.throttle', '120,1'))
    ->name('saspay.webhook');
