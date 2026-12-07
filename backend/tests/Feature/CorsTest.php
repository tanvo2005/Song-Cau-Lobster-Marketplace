<?php

declare(strict_types=1);

namespace Tests\Feature;

use Tests\TestCase;

class CorsTest extends TestCase
{
    public function test_preflight_request_from_allowed_frontend_origin_receives_cors_headers(): void
    {
        $response = $this->withHeaders([
            'Origin' => 'http://localhost:5173',
            'Access-Control-Request-Method' => 'POST',
            'Access-Control-Request-Headers' => 'Authorization, Content-Type',
        ])->options('/api/v1/auth/login');

        $response->assertNoContent();
        $response->assertHeader('Access-Control-Allow-Origin', 'http://localhost:5173');
        $this->assertNull($response->headers->get('Access-Control-Allow-Credentials'));

        $allowedHeaders = strtolower((string) $response->headers->get('Access-Control-Allow-Headers'));
        $this->assertStringContainsString('authorization', $allowedHeaders);
        $this->assertStringContainsString('content-type', $allowedHeaders);
    }

    public function test_api_response_for_secondary_allowed_origin_echoes_exact_origin(): void
    {
        $response = $this->withHeaders([
            'Origin' => 'http://127.0.0.1:5173',
        ])->getJson('/api/v1/me');

        $response->assertUnauthorized();
        $response->assertHeader('Access-Control-Allow-Origin', 'http://127.0.0.1:5173');
    }

    public function test_preflight_and_api_requests_from_disallowed_origin_do_not_allow_origin(): void
    {
        $preflight = $this->withHeaders([
            'Origin' => 'https://evil.example.com',
            'Access-Control-Request-Method' => 'GET',
        ])->options('/api/v1/me');

        $this->assertNull($preflight->headers->get('Access-Control-Allow-Origin'));

        $apiResponse = $this->withHeaders([
            'Origin' => 'https://evil.example.com',
        ])->getJson('/api/v1/me');

        $apiResponse->assertUnauthorized();
        $this->assertNull($apiResponse->headers->get('Access-Control-Allow-Origin'));
    }
}
