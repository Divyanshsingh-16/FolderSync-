<?php

namespace Tests\Feature\Infrastructure;

use App\Support\Http\ProblemDetails;
use Illuminate\Http\Request;
use Tests\TestCase;

class ProblemDetailsTest extends TestCase
{
    public function test_valid_request_id_is_preserved_without_a_request_attribute(): void
    {
        $response = ProblemDetails::make(
            $this->requestWith('valid-id.123:abc'),
            400,
            'bad_request',
            'Bad Request',
        );

        $this->assertSame(400, $response->getStatusCode());
        $this->assertSame('valid-id.123:abc', $response->headers->get('X-Request-Id'));
        $this->assertSame('valid-id.123:abc', $response->getData(true)['request_id']);
    }

    public function test_invalid_request_id_is_replaced_with_a_generated_id(): void
    {
        $response = ProblemDetails::make(
            $this->requestWith("bad\nid"),
            400,
            'bad_request',
            'Bad Request',
        );

        $requestId = $response->headers->get('X-Request-Id');
        $this->assertNotSame("bad\nid", $requestId);
        $this->assertMatchesRegularExpression('/^[0-9A-Z]{26}$/', (string) $requestId);
        $this->assertSame($requestId, $response->getData(true)['request_id']);
    }

    public function test_invalid_request_attribute_falls_back_to_a_valid_header(): void
    {
        $request = $this->requestWith('header-id-123');
        $request->attributes->set('request_id', 'bad$attribute');

        $response = ProblemDetails::make($request, 400, 'bad_request', 'Bad Request');

        $this->assertSame('header-id-123', $response->headers->get('X-Request-Id'));
        $this->assertSame('header-id-123', $response->getData(true)['request_id']);
    }

    public function test_generated_id_is_consistent_between_header_and_json_body(): void
    {
        $response = ProblemDetails::make(
            $this->requestWith('bad$id'),
            400,
            'bad_request',
            'Bad Request',
        );

        $this->assertSame($response->headers->get('X-Request-Id'), $response->getData(true)['request_id']);
    }

    private function requestWith(string $header): Request
    {
        return Request::create('/api/v1/auth/me', 'GET', [], [], [], ['HTTP_X_REQUEST_ID' => $header]);
    }
}
