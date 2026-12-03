<?php

namespace Simonet85\LaravelSasPay\Support;

final class Envelope
{
    /**
     * Unwrap the API response envelope.
     *
     * The live API returns {"success": true, "data": ..., "code": 200}, while
     * the OpenAPI examples are flat. Both shapes are supported: when the body
     * is not enveloped, it is returned unchanged.
     *
     * @param  array<string, mixed>  $body
     * @return array<int|string, mixed>
     */
    public static function unwrap(array $body): array
    {
        if (! array_key_exists('success', $body)) {
            return $body;
        }

        if ($body['success'] !== true) {
            return [];
        }

        $data = $body['data'] ?? [];

        return is_array($data) ? $data : [];
    }

    /**
     * Extract the list of items from any of the supported pagination shapes:
     * page-based ({count,next,previous,results}), cursor-based ({next,previous,results})
     * or a bare JSON array (countries, my-rates, or an enveloped array).
     *
     * @param  array<int|string, mixed>  $body
     * @return array<int, mixed>
     */
    public static function items(array $body): array
    {
        $body = self::unwrap($body);

        if (array_is_list($body)) {
            return $body;
        }

        if (isset($body['results']) && is_array($body['results'])) {
            return array_values($body['results']);
        }

        return [];
    }

    /**
     * Normalize an error response into [message, errorCode, validationErrors].
     *
     * @param  array<int|string, mixed>  $body
     * @return array{0: string, 1: ?string, 2: array<string, mixed>}
     */
    public static function errorFrom(int $status, array $body): array
    {
        if (isset($body['error']) && is_array($body['error'])) {
            $error = $body['error'];

            return [
                (string) ($error['message'] ?? self::defaultMessage($status)),
                isset($error['code']) && is_scalar($error['code']) ? (string) $error['code'] : null,
                isset($error['errors']) && is_array($error['errors']) ? $error['errors'] : [],
            ];
        }

        if (isset($body['message']) || isset($body['code'])) {
            return [
                (string) ($body['message'] ?? self::defaultMessage($status)),
                isset($body['code']) && is_scalar($body['code']) ? (string) $body['code'] : null,
                [],
            ];
        }

        if (self::isValidationMap($body)) {
            $first = null;

            foreach ($body as $messages) {
                if (is_array($messages) && $messages !== []) {
                    $first = (string) reset($messages);
                    break;
                }
            }

            return [$first ?? self::defaultMessage($status), 'validation_error', $body];
        }

        return [self::defaultMessage($status), null, []];
    }

    /**
     * A validation map is an object whose every value is an array of messages.
     */
    public static function isValidationMap(array $body): bool
    {
        if ($body === [] || array_is_list($body)) {
            return false;
        }

        foreach ($body as $messages) {
            if (! is_array($messages)) {
                return false;
            }
        }

        return true;
    }

    public static function defaultMessage(int $status): string
    {
        return match (true) {
            $status === 401 => 'The SasPay API key is missing, invalid or expired.',
            $status === 403 => 'This resource is not allowed for the current SasPay API key.',
            $status === 404 => 'The requested SasPay resource was not found.',
            $status === 409 => 'The request conflicts with the current state of the SasPay resource.',
            $status === 410 => 'The SasPay resource has expired.',
            $status === 422 => 'The SasPay API could not process this request.',
            $status === 429 => 'Too many requests to the SasPay API.',
            $status >= 500 => 'The SasPay API returned a server error.',
            default => 'The SasPay request failed.',
        };
    }
}
