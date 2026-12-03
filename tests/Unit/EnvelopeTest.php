<?php

namespace Simonet85\LaravelSasPay\Tests\Unit;

use PHPUnit\Framework\TestCase;
use Simonet85\LaravelSasPay\Support\Envelope;

class EnvelopeTest extends TestCase
{
    public function test_unwrap_returns_data_from_an_enveloped_body(): void
    {
        $body = ['success' => true, 'data' => ['id' => 'abc'], 'code' => 200];

        $this->assertSame(['id' => 'abc'], Envelope::unwrap($body));
    }

    public function test_unwrap_returns_a_flat_body_unchanged(): void
    {
        $body = ['id' => 'abc', 'status' => 'pending'];

        $this->assertSame($body, Envelope::unwrap($body));
    }

    public function test_unwrap_returns_empty_array_when_success_is_false(): void
    {
        $this->assertSame([], Envelope::unwrap(['success' => false, 'error' => ['message' => 'nope']]));
    }

    public function test_items_handles_bare_lists(): void
    {
        $this->assertSame([['id' => 1], ['id' => 2]], Envelope::items([['id' => 1], ['id' => 2]]));
    }

    public function test_items_handles_page_pagination(): void
    {
        $body = ['count' => 2, 'next' => null, 'previous' => null, 'results' => [['id' => 1], ['id' => 2]]];

        $this->assertSame([['id' => 1], ['id' => 2]], Envelope::items($body));
    }

    public function test_items_handles_cursor_pagination(): void
    {
        $body = ['next' => 'cursor', 'previous' => null, 'results' => [['id' => 9]]];

        $this->assertSame([['id' => 9]], Envelope::items($body));
    }

    public function test_items_unwraps_an_enveloped_list(): void
    {
        $body = ['success' => true, 'data' => [['id' => 1]]];

        $this->assertSame([['id' => 1]], Envelope::items($body));
    }

    public function test_error_from_reads_an_error_object(): void
    {
        [$message, $code, $errors] = Envelope::errorFrom(422, [
            'success' => false,
            'error' => ['message' => 'Invalid phone', 'code' => 'invalid_phone'],
        ]);

        $this->assertSame('Invalid phone', $message);
        $this->assertSame('invalid_phone', $code);
        $this->assertSame([], $errors);
    }

    public function test_error_from_reads_a_flat_error(): void
    {
        [$message, $code] = Envelope::errorFrom(400, ['message' => 'Bad request', 'code' => 400]);

        $this->assertSame('Bad request', $message);
        $this->assertSame('400', $code);
    }

    public function test_error_from_reads_a_validation_map(): void
    {
        [$message, $code, $errors] = Envelope::errorFrom(422, [
            'phone' => ['The phone is invalid.'],
            'amount' => ['The amount must be positive.'],
        ]);

        $this->assertSame('The phone is invalid.', $message);
        $this->assertSame('validation_error', $code);
        $this->assertArrayHasKey('amount', $errors);
    }

    public function test_error_from_falls_back_to_a_default_message(): void
    {
        [$message, $code] = Envelope::errorFrom(503, []);

        $this->assertSame('The SasPay API returned a server error.', $message);
        $this->assertNull($code);
    }
}
