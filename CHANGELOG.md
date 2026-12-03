# Changelog

All notable changes to `laravel-saspay` are documented in this file.
The format follows [Keep a Changelog](https://keepachangelog.com/en/1.1.0/)
and the project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## [1.0.0] - 2026-12-03

### Added

- HTTP client for the SasPay API v1 (sandbox and live base URLs, tolerant response envelope).
- Typed exceptions per HTTP status (authentication, request/validation, rate limit, server, connection, configuration).
- `Idempotency-Key` handling on every money-moving endpoint.
- One service method per endpoint: softpay, checkout sessions, payment verification/OTP/retry, payouts,
  transactions (list, detail, CSV export, PDF invoice), payment links, balances, exchange rates,
  wallet transfers, countries/networks/my-rates, webhook read-only resources and routing logs.
- Signed webhook endpoint with HMAC SHA-256 verification, timestamp tolerance, replay protection
  and `VerifyBeforeDeliver` support.
- `saspay_transactions` persistence with a generic `payable` morph relation and a PHP status enum.
- Events: `SasPayWebhookReceived`, `SasPayPaymentSucceeded`, `SasPayPaymentFailed`,
  `SasPayPaymentRequiresVerification`.
- Commands: `saspay:doctor`, `saspay:verify-pending`, `saspay:test-payment`.
- Facade `SasPay`, config publishing, migration publishing and route toggles.
- Test suite (PHPUnit + Orchestra Testbench, offline HTTP fakes) and GitHub Actions CI.
