<?php

namespace Tests\Feature\Api\V1;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class MeTest extends TestCase
{
    use RefreshDatabase;

    public function test_returns_the_authenticated_user(): void
    {
        $user = User::factory()->create(['name' => 'Asha Patel']);

        $response = $this->withHeaders($this->bearerFor($user))->getJson('/api/v1/me');

        $this->assertApiEnvelope($response, true)
            ->assertOk()
            ->assertJsonPath('data.user.id', $user->id)
            ->assertJsonPath('data.user.name', 'Asha Patel')
            ->assertJsonPath('data.user.role', 'student')
            ->assertJsonMissingPath('data.user.password')
            ->assertJsonMissingPath('data.user.remember_token');
    }

    public function test_requires_a_token(): void
    {
        $response = $this->getJson('/api/v1/me');

        $this->assertApiEnvelope($response, false)->assertUnauthorized();
    }

    public function test_rejects_an_invalid_token(): void
    {
        $this->withToken('1|not-a-real-token')->getJson('/api/v1/me')->assertUnauthorized();
    }

    public function test_rejects_an_expired_token(): void
    {
        $user = User::factory()->create();
        $token = $user->createToken('old-phone', ['*'], now()->subMinute())->plainTextToken;

        $this->withToken($token)->getJson('/api/v1/me')->assertUnauthorized();
    }

    public function test_session_cookie_does_not_authenticate_the_api(): void
    {
        $user = User::factory()->create();

        // Logged in on the website (session guard) but no Bearer token.
        $this->actingAs($user, 'web')->getJson('/api/v1/me')->assertUnauthorized();
    }

    public function test_suspended_user_token_is_rejected(): void
    {
        $user = User::factory()->suspended()->create();

        $response = $this->withHeaders($this->bearerFor($user))->getJson('/api/v1/me');

        $this->assertApiEnvelope($response, false)
            ->assertForbidden()
            ->assertJsonPath('message', 'Your account has been suspended. Please contact support.');
    }

    public function test_returns_json_even_without_accept_header(): void
    {
        $this->get('/api/v1/me')
            ->assertUnauthorized()
            ->assertHeader('Content-Type', 'application/json')
            ->assertJsonPath('success', false);
    }
}
