<?php

namespace Tests\Feature\Api\V1\Auth;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class LoginTest extends TestCase
{
    use RefreshDatabase;

    private const URL = '/api/v1/auth/login';

    public function test_user_can_log_in_with_valid_credentials(): void
    {
        $user = User::factory()->create(['email' => 'asha@example.com']);

        $response = $this->postJson(self::URL, [
            'email' => 'asha@example.com',
            'password' => 'password',
            'device_name' => 'Pixel 8',
        ]);

        $this->assertApiEnvelope($response, true)
            ->assertOk()
            ->assertJsonPath('message', 'Logged in.')
            ->assertJsonPath('data.token_type', 'Bearer')
            ->assertJsonPath('data.user.id', $user->id)
            ->assertJsonStructure(['data' => ['token', 'expires_at', 'user']]);

        $this->assertNotNull($user->fresh()->last_login_at);
        $this->assertSame(1, $user->tokens()->where('name', 'Pixel 8')->count());
    }

    public function test_token_expires_according_to_config(): void
    {
        config(['studymate.api_token_expiration_days' => 30]);
        $this->freezeTime();
        User::factory()->create(['email' => 'asha@example.com']);

        $this->postJson(self::URL, ['email' => 'asha@example.com', 'password' => 'password'])
            ->assertOk()
            ->assertJsonPath('data.expires_at', now()->addDays(30)->toIso8601String());
    }

    public function test_email_is_case_insensitive(): void
    {
        User::factory()->create(['email' => 'asha@example.com']);

        $this->postJson(self::URL, ['email' => 'ASHA@example.com', 'password' => 'password'])
            ->assertOk();
    }

    public function test_wrong_password_returns_422(): void
    {
        User::factory()->create(['email' => 'asha@example.com']);

        $response = $this->postJson(self::URL, ['email' => 'asha@example.com', 'password' => 'wrong-password']);

        $this->assertApiEnvelope($response, false)
            ->assertUnprocessable()
            ->assertJsonPath('errors.email.0', 'These credentials do not match our records.');
    }

    public function test_unknown_email_returns_the_same_error(): void
    {
        $this->postJson(self::URL, ['email' => 'nobody@example.com', 'password' => 'password'])
            ->assertUnprocessable()
            ->assertJsonPath('errors.email.0', 'These credentials do not match our records.');
    }

    public function test_missing_fields_return_validation_errors(): void
    {
        $this->postJson(self::URL, [])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['email', 'password'], 'errors');
    }

    public function test_suspended_user_cannot_log_in(): void
    {
        User::factory()->suspended()->create(['email' => 'asha@example.com']);

        $response = $this->postJson(self::URL, ['email' => 'asha@example.com', 'password' => 'password']);

        $this->assertApiEnvelope($response, false)
            ->assertForbidden()
            ->assertJsonPath('message', 'Your account has been suspended. Please contact support.');

        $this->assertDatabaseCount('personal_access_tokens', 0);
    }

    public function test_login_is_rate_limited_per_email(): void
    {
        User::factory()->create(['email' => 'asha@example.com']);

        for ($i = 0; $i < 5; $i++) {
            $this->postJson(self::URL, ['email' => 'asha@example.com', 'password' => 'wrong'])->assertUnprocessable();
        }

        $response = $this->postJson(self::URL, ['email' => 'asha@example.com', 'password' => 'password']);

        $this->assertApiEnvelope($response, false)
            ->assertTooManyRequests()
            ->assertHeader('Retry-After');
    }
}
