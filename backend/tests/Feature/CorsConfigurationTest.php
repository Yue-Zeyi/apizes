<?php

namespace Tests\Feature;

class CorsConfigurationTest extends PlatformTestCase
{
    public function test_configured_console_origin_can_preflight_api_requests(): void
    {
        config(['cors.allowed_origins' => ['https://console.example.test']]);

        $this->withHeaders([
            'Origin' => 'https://console.example.test',
            'Access-Control-Request-Method' => 'GET',
            'Access-Control-Request-Headers' => 'Authorization, X-Request-Id',
        ])->options('/api/health')
            ->assertNoContent()
            ->assertHeader('Access-Control-Allow-Origin', 'https://console.example.test')
            ->assertHeader('Access-Control-Allow-Methods')
            ->assertHeader('Access-Control-Allow-Headers')
            ->assertHeader('Access-Control-Allow-Credentials', 'true');
    }

    public function test_unconfigured_origin_does_not_receive_cors_access(): void
    {
        config(['cors.allowed_origins' => ['https://console.example.test']]);

        $this->withHeaders(['Origin' => 'https://untrusted.example.test'])
            ->getJson('/api/health')
            ->assertOk()
            // Fruitcake keeps the configured single origin and the credential
            // capability on the response, but never reflects the untrusted
            // origin, so the browser rejects the cross-origin response.
            ->assertHeader('Access-Control-Allow-Origin', 'https://console.example.test')
            ->assertHeader('Access-Control-Allow-Credentials', 'true');
    }

    public function test_console_origin_can_preflight_an_xsrf_protected_write_request(): void
    {
        config(['cors.allowed_origins' => ['https://console.example.test']]);

        $response = $this->withHeaders([
            'Origin' => 'https://console.example.test',
            'Access-Control-Request-Method' => 'POST',
            'Access-Control-Request-Headers' => 'Content-Type, X-XSRF-TOKEN',
        ])->options('/api/auth/login')->assertNoContent();

        $this->assertStringContainsString(
            'x-xsrf-token',
            strtolower((string) $response->headers->get('Access-Control-Allow-Headers'))
        );
        $response->assertHeader('Access-Control-Allow-Credentials', 'true');
    }
}
