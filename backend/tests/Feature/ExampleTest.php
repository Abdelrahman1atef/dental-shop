<?php

namespace Tests\Feature;

// use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ExampleTest extends TestCase
{
    /**
     * A basic test example.
     */
    public function test_the_application_returns_a_successful_response(): void
    {
        $response = $this->get('/up');

        $response->assertOk()->assertHeader('X-Request-ID');
    }

    public function test_unimplemented_api_route_returns_a_localized_error(): void
    {
        $response = $this->getJson('/api/v1/unimplemented', [
            'Accept-Language' => 'ar',
            'X-Request-ID' => 'client-id',
        ]);

        $response->assertNotFound()->assertExactJson([
            'status' => false,
            'message' => 'المورد غير موجود.',
            'code' => 'RESOURCE_NOT_FOUND',
            'data' => null,
        ]);

        $this->assertMatchesRegularExpression('/^[a-f0-9-]{36}$/', $response->headers->get('X-Request-ID', ''));
    }
}
