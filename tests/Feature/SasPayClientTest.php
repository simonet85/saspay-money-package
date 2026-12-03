<?php

namespace Simonet85\LaravelSasPay\Tests\Feature;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Simonet85\LaravelSasPay\Exceptions\SasPayAuthenticationException;
use Simonet85\LaravelSasPay\Exceptions\SasPayConfigurationException;
use Simonet85\LaravelSasPay\Exceptions\SasPayConnectionException;
use Simonet85\LaravelSasPay\Exceptions\SasPayRateLimitException;
use Simonet85\LaravelSasPay\Exceptions\SasPayRequestException;
use Simonet85\LaravelSasPay\Exceptions\SasPayServerException;
use Simonet85\LaravelSasPay\SasPayClient;
use Simonet85\LaravelSasPay\SasPayService;
use Simonet85\LaravelSasPay\Tests\TestCase;

class SasPayClientTest extends TestCase
{
    private function client(int $retries = 0, int $retrySleepMs = 0): SasPayClient
    {
        return new SasPayClient(
            baseUrl: 'https://saspay.test/api/v1',
            apiKey: 'sk_test_package_key',
            timeout: 5,
            verifySsl: true,
            retries: $retries,
            retrySleepMs: $retrySleepMs,
            maxRetrySleepMs: 0,
        );
    }

    public function test_it_sends_the_bearer_token_and_unwraps_the_envelope(): void
    {
        Http::fake(['*' => Http::response(['success' => true, 'data' => ['id' => 'pay_1', 'status' => 'pending']])]);

        $result = $this->app->make(SasPayService::class)->softpay([
            'amount' => '1000.00',
            'currency' => 'XOF',
            'country' => 'BJ',
            'network' => 'mtn_bj',
        ]);

        $this->assertSame('pay_1', $result['id']);

        Http::assertSent(function (Request $request) {
            return $request->url() === 'https://saspay.test/api/v1/payments/softpay/'
                && $request->method() === 'POST'
                && $request->hasHeader('Authorization', 'Bearer sk_test_package_key')
                && $request->hasHeader('Idempotency-Key')
                && $request->data()['amount'] === '1000.00';
        });
    }

    public function test_it_accepts_a_flat_response_body(): void
    {
        Http::fake(['*' => Http::response(['id' => 'flat_1', 'status' => 'success'])]);

        $result = $this->app->make(SasPayService::class)->verifyPayment('flat_1');

        $this->assertSame('flat_1', $result['id']);
        Http::assertSent(fn (Request $request) => $request->url() === 'https://saspay.test/api/v1/payments/flat_1/verify/');
    }

    public function test_it_cleans_query_filters_but_keeps_zero_and_false(): void
    {
        Http::fake(['*' => Http::response(['success' => true, 'data' => []])]);

        $this->app->make(SasPayService::class)->listTransactions([
            'page' => 1,
            'search' => '',
            'status' => null,
            'per_page' => 0,
        ]);

        Http::assertSent(function (Request $request) {
            $query = [];
            parse_str((string) parse_url($request->url(), PHP_URL_QUERY), $query);

            return $query === ['page' => '1', 'per_page' => '0'];
        });
    }

    public function test_a_401_raises_an_authentication_exception(): void
    {
        Http::fake(['*' => Http::response(['message' => 'Unauthenticated.'], 401)]);

        try {
            $this->app->make(SasPayService::class)->listMyRates();
            $this->fail('An authentication exception was expected.');
        } catch (SasPayAuthenticationException $exception) {
            $this->assertSame(401, $exception->status());
            $this->assertSame('Unauthenticated.', $exception->getMessage());
        }
    }

    public function test_a_422_raises_a_request_exception_with_field_errors(): void
    {
        Http::fake(['*' => Http::response([
            'phone' => ['The phone number is invalid.'],
            'amount' => ['The amount must be positive.'],
        ], 422)]);

        try {
            $this->app->make(SasPayService::class)->softpay([]);
            $this->fail('A request exception was expected.');
        } catch (SasPayRequestException $exception) {
            $this->assertSame(422, $exception->status());
            $this->assertSame('The phone number is invalid.', $exception->getMessage());
            $this->assertArrayHasKey('amount', $exception->errors());
        }
    }

    public function test_a_429_exposes_the_retry_after_value(): void
    {
        Http::fake(['*' => Http::response(['message' => 'Slow down'], 429, ['Retry-After' => '12'])]);

        try {
            $this->app->make(SasPayService::class)->listCountries();
            $this->fail('A rate limit exception was expected.');
        } catch (SasPayRateLimitException $exception) {
            $this->assertSame(429, $exception->status());
            $this->assertSame(12, $exception->retryAfter());
        }
    }

    public function test_a_500_raises_a_server_exception(): void
    {
        Http::fake(['*' => Http::response(['error' => ['message' => 'Boom']], 500)]);

        $this->expectException(SasPayServerException::class);

        $this->app->make(SasPayService::class)->listCountries();
    }

    public function test_a_404_raises_a_request_exception(): void
    {
        Http::fake(['*' => Http::response([], 404)]);

        try {
            $this->app->make(SasPayService::class)->getTransaction('missing');
            $this->fail('A request exception was expected.');
        } catch (SasPayRequestException $exception) {
            $this->assertSame(404, $exception->status());
            $this->assertSame('The requested SasPay resource was not found.', $exception->getMessage());
        }
    }

    public function test_a_connection_failure_is_wrapped(): void
    {
        Http::fake(fn () => throw new ConnectionException('Connection refused'));

        try {
            $this->client()->get('/countries/');
            $this->fail('A connection exception was expected.');
        } catch (SasPayConnectionException $exception) {
            $this->assertStringContainsString('Connection refused', $exception->getMessage());
        }
    }

    public function test_get_requests_are_retried_on_server_errors(): void
    {
        Http::fake(['*' => Http::sequence()
            ->pushStatus(500)
            ->push(['success' => true, 'data' => ['ok' => true]])]);

        $result = $this->client(retries: 2)->get('/countries/');

        $this->assertSame(['ok' => true], $result);
        Http::assertSentCount(2);
    }

    public function test_a_post_without_an_idempotency_key_is_never_retried(): void
    {
        Http::fake(['*' => Http::response(['message' => 'Boom'], 500)]);

        try {
            $this->client(retries: 2)->post('/payments/softpay/', ['amount' => '1.00']);
            $this->fail('A server exception was expected.');
        } catch (SasPayServerException) {
            Http::assertSentCount(1);
        }
    }

    public function test_a_post_with_an_idempotency_key_is_retried(): void
    {
        Http::fake(['*' => Http::sequence()
            ->pushStatus(429)
            ->push(['success' => true, 'data' => ['id' => 'pay_2']])]);

        $result = $this->client(retries: 2)->postIdempotent('/payments/softpay/', ['amount' => '1.00'], 'stable-key');

        $this->assertSame('pay_2', $result['id']);
        Http::assertSentCount(2);
        Http::assertSent(fn (Request $request) => $request->hasHeader('Idempotency-Key', 'stable-key'));
    }

    public function test_it_downloads_binary_bodies(): void
    {
        Http::fake(['*' => Http::response("id,amount\n1,100.00", 200, ['Content-Type' => 'text/csv'])]);

        $csv = $this->app->make(SasPayService::class)->exportTransactions(['status' => 'success']);

        $this->assertStringContainsString('id,amount', $csv);
        Http::assertSent(function (Request $request) {
            return str_starts_with($request->url(), 'https://saspay.test/api/v1/transactions/export/')
                && $request->hasHeader('Accept', 'text/csv');
        });
    }

    public function test_the_url_helper_escapes_identifiers_and_adds_a_trailing_slash(): void
    {
        $client = $this->client();

        $this->assertSame('https://saspay.test/api/v1/payments/a%2Fb/verify/', $client->url('/payments/a%2Fb/verify'));
        $this->assertSame('https://saspay.test/api/v1/countries/', $client->url('countries/'));
    }

    public function test_an_empty_base_url_is_a_configuration_error(): void
    {
        $this->expectException(SasPayConfigurationException::class);

        (new SasPayClient(''))->get('/countries/');
    }
}
