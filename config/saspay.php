<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Environment
    |--------------------------------------------------------------------------
    |
    | "sandbox" or "live". SasPay selects the environment by the base URL you
    | call, never by the key prefix: an `sk_test_...` key used against the
    | live base URL moves real money. The prefix is only a label.
    |
    */

    'environment' => env('SASPAY_ENVIRONMENT', 'sandbox'),

    /*
    |--------------------------------------------------------------------------
    | Base URLs
    |--------------------------------------------------------------------------
    |
    | Override `base_url` to route to a custom endpoint (tests, proxy). When it
    | is empty, the URL matching `environment` is used.
    |
    */

    'base_url' => env('SASPAY_BASE_URL'),

    'base_urls' => [
        'sandbox' => 'https://sandbox-api.saspay.me/api/v1',
        'live' => 'https://api.saspay.me/api/v1',
    ],

    /*
    |--------------------------------------------------------------------------
    | Credentials
    |--------------------------------------------------------------------------
    |
    | The API key is a server-side secret (`sk_test_...` or `sk_live_...`).
    | The webhook secret is shown only once, at creation or rotation, in the
    | SasPay dashboard. Never commit either of them.
    |
    */

    'api_key' => env('SASPAY_API_KEY'),

    'webhook_secret' => env('SASPAY_WEBHOOK_SECRET'),

    /*
    |--------------------------------------------------------------------------
    | HTTP client
    |--------------------------------------------------------------------------
    */

    'timeout' => (int) env('SASPAY_TIMEOUT', 30),

    'verify_ssl' => filter_var(env('SASPAY_VERIFY_SSL', true), FILTER_VALIDATE_BOOLEAN),

    'retry' => [
        'times' => (int) env('SASPAY_RETRY_TIMES', 2),
        'sleep_ms' => (int) env('SASPAY_RETRY_SLEEP', 200),
        'max_sleep_ms' => (int) env('SASPAY_RETRY_MAX_SLEEP', 2000),
    ],

    /*
    |--------------------------------------------------------------------------
    | Routes
    |--------------------------------------------------------------------------
    |
    | Only the signed webhook endpoint is exposed. It is registered outside the
    | `web` middleware group, so CSRF protection does not apply.
    |
    */

    'routes' => [
        'enabled' => filter_var(env('SASPAY_ROUTES_ENABLED', true), FILTER_VALIDATE_BOOLEAN),
        'prefix' => env('SASPAY_ROUTE_PREFIX', 'api/saspay'),
        'path' => env('SASPAY_ROUTE_PATH', 'webhook'),
        'middleware' => ['api'],
        'throttle' => env('SASPAY_WEBHOOK_THROTTLE', '120,1'),
    ],

    /*
    |--------------------------------------------------------------------------
    | Webhooks
    |--------------------------------------------------------------------------
    |
    | tolerance_seconds: maximum age of X-Webhook-Timestamp (spec: 300s).
    | dedupe_seconds: window during which an identical delivery is ignored.
    | require_verification: when true, a signed webhook only moves a payment to
    | "processing"; it becomes "paid" after GET /payments/{id}/verify/ returns
    | SUCCESS (VerifyBeforeDeliver).
    |
    */

    'webhook' => [
        'tolerance_seconds' => (int) env('SASPAY_WEBHOOK_TOLERANCE', 300),
        'dedupe_seconds' => (int) env('SASPAY_WEBHOOK_DEDUPE', 600),
        'require_verification' => filter_var(env('SASPAY_VERIFY_BEFORE_DELIVER', false), FILTER_VALIDATE_BOOLEAN),
    ],

    /*
    |--------------------------------------------------------------------------
    | Database
    |--------------------------------------------------------------------------
    |
    | Connection used by the SasPayTransaction model. Empty = default.
    |
    */

    'database' => [
        'connection' => env('SASPAY_DB_CONNECTION'),
    ],

    'default_currency' => env('SASPAY_DEFAULT_CURRENCY', 'XOF'),

];
