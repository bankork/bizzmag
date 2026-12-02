<?php

namespace Tests\Feature\Http;

use Tests\TestCase;

/**
 * SEC-006 and P6 hardening (H3): every API response carries the security
 * headers, and HSTS once the API is served over https.
 */
class SecurityHeadersTest extends TestCase
{
    public function test_api_responses_carry_the_security_headers_without_hsts_over_plain_http(): void
    {
        config(['app.url' => 'http://localhost']);

        $this->getJson('api/v1/meta')->assertOk()
            ->assertHeader('X-Content-Type-Options', 'nosniff')
            ->assertHeader('X-Frame-Options', 'DENY')
            ->assertHeader('Referrer-Policy', 'strict-origin-when-cross-origin')
            ->assertHeaderMissing('Strict-Transport-Security');
    }

    public function test_hsts_is_sent_when_the_api_is_on_https_even_for_errors(): void
    {
        config(['app.url' => 'https://api.salon.example']);

        $this->getJson('api/v1/meta')->assertHeader('Strict-Transport-Security', 'max-age=31536000');
        $this->getJson('api/v1/me')->assertUnauthorized()->assertHeader('Strict-Transport-Security', 'max-age=31536000');
    }

    public function test_api_responses_are_never_stored_by_a_cache_unless_they_say_otherwise(): void
    {
        $this->getJson('api/v1/meta')->assertHeader('Cache-Control', 'no-store, private');
        $this->getJson('api/v1/me')->assertUnauthorized()->assertHeader('Cache-Control', 'no-store, private');
    }
}
