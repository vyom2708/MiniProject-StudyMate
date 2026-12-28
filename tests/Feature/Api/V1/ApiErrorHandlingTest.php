<?php

namespace Tests\Feature\Api\V1;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

class ApiErrorHandlingTest extends TestCase
{
    use RefreshDatabase;

    public function test_unknown_endpoint_returns_404_envelope(): void
    {
        $response = $this->getJson('/api/v1/does-not-exist');

        $this->assertApiEnvelope($response, false)
            ->assertNotFound()
            ->assertJsonPath('message', 'Endpoint not found.');
    }

    public function test_wrong_http_method_returns_405_envelope(): void
    {
        $response = $this->getJson('/api/v1/auth/login');

        $this->assertApiEnvelope($response, false)
            ->assertMethodNotAllowed()
            ->assertJsonPath('message', 'Method not allowed.');
    }

    public function test_server_errors_hide_details_when_debug_is_off(): void
    {
        config(['app.debug' => false]);

        Route::middleware('api')->get('/api/v1/_boom', fn () => throw new \RuntimeException('secret internals'));

        $response = $this->getJson('/api/v1/_boom');

        $this->assertApiEnvelope($response, false)
            ->assertStatus(500)
            ->assertJsonPath('message', 'Server error. Please try again later.')
            ->assertJsonMissingPath('debug');

        $this->assertStringNotContainsString('secret internals', $response->getContent());
    }
}
