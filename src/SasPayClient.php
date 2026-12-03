<?php

namespace Simonet85\LaravelSasPay;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Simonet85\LaravelSasPay\Exceptions\SasPayAuthenticationException;
use Simonet85\LaravelSasPay\Exceptions\SasPayConfigurationException;
use Simonet85\LaravelSasPay\Exceptions\SasPayConnectionException;
use Simonet85\LaravelSasPay\Exceptions\SasPayException;
use Simonet85\LaravelSasPay\Exceptions\SasPayRateLimitException;
use Simonet85\LaravelSasPay\Exceptions\SasPayRequestException;
use Simonet85\LaravelSasPay\Exceptions\SasPayServerException;
use Simonet85\LaravelSasPay\Support\Envelope;
use Simonet85\LaravelSasPay\Support\Query;

class SasPayClient
{
    public function __construct(
        protected string $baseUrl,
        protected string $apiKey = '',
        protected int $timeout = 30,
        protected bool $verifySsl = true,
        protected int $retries = 2,
        protected int $retrySleepMs = 200,
        protected int $maxRetrySleepMs = 2000,
    ) {
    }

    public function configured(): bool
    {
        return trim($this->baseUrl) !== '';
    }

    public function baseUrl(): string
    {
        return rtrim($this->baseUrl, '/');
    }

    /**
     * @param  array<string, mixed>  $query
     * @return array<int|string, mixed>
     */
    public function get(string $path, array $query = []): array
    {
        return $this->request('GET', $path, [], $query);
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array<int|string, mixed>
     */
    public function post(string $path, array $payload = []): array
    {
        return $this->request('POST', $path, $payload);
    }

    /**
     * POST a money-moving request with an Idempotency-Key. When no key is given,
     * a UUID is generated once per logical intention and reused across retries.
     *
     * @param  array<string, mixed>  $payload
     * @return array<int|string, mixed>
     */
    public function postIdempotent(string $path, array $payload = [], ?string $idempotencyKey = null): array
    {
        $idempotencyKey = $idempotencyKey ?: (string) Str::uuid();

        return $this->request('POST', $path, $payload, [], $idempotencyKey);
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array<int|string, mixed>
     */
    public function put(string $path, array $payload = []): array
    {
        return $this->request('PUT', $path, $payload);
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array<int|string, mixed>
     */
    public function patch(string $path, array $payload = []): array
    {
        return $this->request('PATCH', $path, $payload);
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array<int|string, mixed>
     */
    public function delete(string $path, array $payload = []): array
    {
        return $this->request('DELETE', $path, $payload);
    }

    /**
     * Download a binary resource (CSV export, PDF invoice).
     *
     * @param  array<string, mixed>  $query
     */
    public function raw(string $path, array $query = [], string $accept = 'application/octet-stream'): string
    {
        return $this->sendWithRetries('GET', $this->url($path), [], $query, null, $accept)->body();
    }

    /**
     * @param  array<string, mixed>  $payload
     * @param  array<string, mixed>  $query
     * @return array<int|string, mixed>
     */
    protected function request(
        string $method,
        string $path,
        array $payload = [],
        array $query = [],
        ?string $idempotencyKey = null,
    ): array {
        $response = $this->sendWithRetries($method, $this->url($path), $payload, $query, $idempotencyKey, 'application/json');

        $decoded = $response->json();

        return is_array($decoded) ? Envelope::unwrap($decoded) : [];
    }

    /**
     * @param  array<string, mixed>  $payload
     * @param  array<string, mixed>  $query
     */
    protected function sendWithRetries(
        string $method,
        string $url,
        array $payload,
        array $query,
        ?string $idempotencyKey,
        string $accept,
    ): Response {
        $maxAttempts = max(1, $this->retries + 1);

        for ($attempt = 1; ; $attempt++) {
            try {
                $response = $this->send($method, $url, $payload, $query, $idempotencyKey, $accept);
            } catch (ConnectionException $exception) {
                if ($attempt < $maxAttempts && $this->isRetryable($method, $idempotencyKey)) {
                    $this->sleep($attempt);

                    continue;
                }

                throw new SasPayConnectionException(
                    'Could not reach the SasPay API: '.$exception->getMessage(),
                    'connection_error',
                    ['url' => $url, 'method' => $method],
                    $exception,
                );
            }

            if ($response->successful()) {
                return $response;
            }

            $status = $response->status();
            $retryable = $status === 429 || $status >= 500;

            if ($retryable && $attempt < $maxAttempts && $this->isRetryable($method, $idempotencyKey)) {
                $this->sleep($attempt, $status === 429 ? $this->retryAfter($response) : null);

                continue;
            }

            throw $this->toException($response, $status);
        }
    }

    /**
     * @param  array<string, mixed>  $payload
     * @param  array<string, mixed>  $query
     */
    protected function send(
        string $method,
        string $url,
        array $payload,
        array $query,
        ?string $idempotencyKey,
        string $accept,
    ): Response {
        $request = Http::timeout($this->timeout)
            ->withOptions(['verify' => $this->verifySsl])
            ->withHeaders($this->headers($idempotencyKey))
            ->accept($accept);

        return match ($method) {
            'GET' => $request->get($url, Query::clean($query)),
            'POST' => $request->asJson()->post($url, $payload),
            'PUT' => $request->asJson()->put($url, $payload),
            'PATCH' => $request->asJson()->patch($url, $payload),
            'DELETE' => $request->asJson()->delete($url, $payload),
            default => throw new SasPayConfigurationException('Unsupported HTTP method: '.$method),
        };
    }

    /**
     * @return array<string, string>
     */
    protected function headers(?string $idempotencyKey): array
    {
        $headers = [];

        if (trim($this->apiKey) !== '') {
            $headers['Authorization'] = 'Bearer '.$this->apiKey;
        }

        if ($idempotencyKey !== null && $idempotencyKey !== '') {
            $headers['Idempotency-Key'] = $idempotencyKey;
        }

        return $headers;
    }

    public function url(string $path): string
    {
        if (trim($this->baseUrl) === '') {
            throw new SasPayConfigurationException('The SasPay base URL is not configured.');
        }

        $path = '/'.ltrim($path, '/');

        if (! str_ends_with($path, '/')) {
            $path .= '/';
        }

        return $this->baseUrl().$path;
    }

    /**
     * Safe to replay: idempotent HTTP methods, or a POST protected by a stable
     * Idempotency-Key. A POST without a key must never be retried automatically.
     */
    protected function isRetryable(string $method, ?string $idempotencyKey): bool
    {
        if (in_array($method, ['GET', 'PUT', 'DELETE'], true)) {
            return true;
        }

        return $idempotencyKey !== null && $idempotencyKey !== '';
    }

    protected function sleep(int $attempt, ?int $retryAfterSeconds = null): void
    {
        $delayMs = $retryAfterSeconds !== null
            ? $retryAfterSeconds * 1000
            : $this->retrySleepMs * (2 ** max(0, $attempt - 1));

        $delayMs = max(0, min($delayMs, $this->maxRetrySleepMs));

        if ($delayMs > 0) {
            usleep($delayMs * 1000);
        }
    }

    protected function retryAfter(Response $response): ?int
    {
        $value = $response->header('Retry-After');

        return is_numeric($value) ? max(0, (int) $value) : null;
    }

    protected function toException(Response $response, int $status): SasPayException
    {
        $body = $response->json();
        $body = is_array($body) ? $body : [];

        [$message, $errorCode, $errors] = Envelope::errorFrom($status, $body);

        return match (true) {
            $status === 401, $status === 403 => new SasPayAuthenticationException(
                $message, $status, $errorCode, $errors, $body,
            ),
            $status === 429 => new SasPayRateLimitException(
                $message, $status, $errorCode, $errors, $body, null, $this->retryAfter($response),
            ),
            $status >= 500 => new SasPayServerException($message, $status, $errorCode, $body),
            default => new SasPayRequestException($message, $status, $errorCode, $errors, $body),
        };
    }
}
