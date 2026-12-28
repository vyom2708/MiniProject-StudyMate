<?php

namespace Tests\Feature\Api\V1\Auth;

use App\Enums\UserRole;
use App\Enums\UserStatus;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class RegisterTest extends TestCase
{
    use RefreshDatabase;

    private const URL = '/api/v1/auth/register';

    private function payload(array $overrides = []): array
    {
        return array_merge([
            'name' => 'Asha Patel',
            'email' => 'asha@example.com',
            'password' => 'secret123',
            'password_confirmation' => 'secret123',
            'device_name' => 'Pixel 8',
        ], $overrides);
    }

    public function test_student_can_register_and_receives_a_token(): void
    {
        $response = $this->postJson(self::URL, $this->payload());

        $this->assertApiEnvelope($response, true)
            ->assertCreated()
            ->assertJsonPath('message', 'Account created.')
            ->assertJsonPath('data.token_type', 'Bearer')
            ->assertJsonPath('data.user.email', 'asha@example.com')
            ->assertJsonPath('data.user.role', 'student')
            ->assertJsonPath('data.user.status', 'active')
            ->assertJsonMissingPath('data.user.password')
            ->assertJsonStructure(['data' => ['token', 'token_type', 'expires_at', 'user' => ['id', 'name', 'email', 'role', 'status', 'created_at']]]);

        $this->assertDatabaseHas('users', ['email' => 'asha@example.com']);
        $this->assertDatabaseHas('personal_access_tokens', ['name' => 'Pixel 8']);

        // The returned token works immediately.
        $this->withToken($response->json('data.token'))
            ->getJson('/api/v1/me')
            ->assertOk()
            ->assertJsonPath('data.user.email', 'asha@example.com');
    }

    public function test_client_cannot_choose_role_or_status(): void
    {
        $this->postJson(self::URL, $this->payload(['role' => 'admin', 'status' => 'suspended']))
            ->assertCreated()
            ->assertJsonPath('data.user.role', 'student');

        $user = User::where('email', 'asha@example.com')->firstOrFail();
        $this->assertSame(UserRole::Student, $user->role);
        $this->assertSame(UserStatus::Active, $user->status);
    }

    public function test_email_is_normalised_to_lowercase(): void
    {
        $this->postJson(self::URL, $this->payload(['email' => '  Asha@Example.COM ']))
            ->assertCreated()
            ->assertJsonPath('data.user.email', 'asha@example.com');
    }

    public function test_validation_errors_use_the_envelope(): void
    {
        $response = $this->postJson(self::URL, [
            'name' => '',
            'email' => 'not-an-email',
            'password' => 'short',
            'password_confirmation' => 'different',
        ]);

        $this->assertApiEnvelope($response, false)
            ->assertUnprocessable()
            ->assertJsonPath('message', 'The given data was invalid.')
            ->assertJsonValidationErrors(['name', 'email', 'password'], 'errors');
    }

    public function test_email_must_be_unique(): void
    {
        User::factory()->create(['email' => 'asha@example.com']);

        $this->postJson(self::URL, $this->payload())
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['email'], 'errors');
    }

    public function test_registration_is_rate_limited(): void
    {
        for ($i = 0; $i < 5; $i++) {
            $this->postJson(self::URL, $this->payload(['email' => "user{$i}@example.com"]))->assertCreated();
        }

        $response = $this->postJson(self::URL, $this->payload(['email' => 'user99@example.com']));

        $this->assertApiEnvelope($response, false)
            ->assertTooManyRequests()
            ->assertHeader('Retry-After');
    }
}
