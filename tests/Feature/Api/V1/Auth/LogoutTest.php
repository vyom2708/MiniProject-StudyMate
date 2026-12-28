<?php

namespace Tests\Feature\Api\V1\Auth;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class LogoutTest extends TestCase
{
    use RefreshDatabase;

    public function test_logout_revokes_only_the_current_token(): void
    {
        $user = User::factory()->create();
        $phone = $user->createToken('phone')->plainTextToken;
        $tablet = $user->createToken('tablet')->plainTextToken;

        $response = $this->withToken($phone)->postJson('/api/v1/auth/logout');

        $this->assertApiEnvelope($response, true)
            ->assertOk()
            ->assertJsonPath('message', 'Logged out.');

        $this->assertSame(['tablet'], $user->tokens()->pluck('name')->all());

        // Clear the guard's cached user so the next request re-authenticates.
        $this->app['auth']->forgetGuards();

        $this->withToken($phone)->getJson('/api/v1/me')->assertUnauthorized();

        $this->app['auth']->forgetGuards();

        $this->withToken($tablet)->getJson('/api/v1/me')->assertOk();
    }

    public function test_logout_requires_a_token(): void
    {
        $response = $this->postJson('/api/v1/auth/logout');

        $this->assertApiEnvelope($response, false)
            ->assertUnauthorized()
            ->assertJsonPath('message', 'Unauthenticated.');
    }
}
