<?php

namespace Tests\Feature\Api\V1;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class ProfileTest extends TestCase
{
    use RefreshDatabase;

    public function test_updates_the_name_in_proper_case(): void
    {
        $user = User::factory()->create(['name' => 'Old Name', 'email' => 'asha@example.com']);

        $response = $this->withHeaders($this->bearerFor($user))->patchJson('/api/v1/me', [
            'name' => '  ASHA   PATEL ',
            'email' => 'hacker@example.com',
            'role' => 'admin',
        ]);

        $this->assertApiEnvelope($response, true)
            ->assertOk()
            ->assertJsonPath('message', 'Profile updated.')
            ->assertJsonPath('data.user.name', 'Asha Patel')
            ->assertJsonPath('data.user.email', 'asha@example.com')
            ->assertJsonPath('data.user.role', 'student');

        $this->assertSame('Asha Patel', $user->fresh()->name);
    }

    public function test_update_validates_the_name(): void
    {
        $user = User::factory()->create();
        $headers = $this->bearerFor($user);

        $this->assertApiEnvelope($this->withHeaders($headers)->patchJson('/api/v1/me', []), false)
            ->assertUnprocessable()
            ->assertJsonValidationErrors('name');

        $this->withHeaders($headers)->patchJson('/api/v1/me', ['name' => 'A'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('name');
    }

    public function test_profile_endpoints_require_a_token(): void
    {
        $this->patchJson('/api/v1/me', ['name' => 'Someone'])->assertUnauthorized();
        $this->patchJson('/api/v1/me/password', [])->assertUnauthorized();
        $this->postJson('/api/v1/auth/logout-all')->assertUnauthorized();
    }

    public function test_changes_the_password_and_signs_out_other_devices(): void
    {
        config(['session.driver' => 'database']);
        $user = User::factory()->create();
        $other = User::factory()->create();

        $current = $user->createToken('this-phone')->plainTextToken;
        $user->createToken('old-tablet');
        $other->createToken('someone-else');
        $this->insertSession('web-1', $user);
        $this->insertSession('web-other-user', $other);

        $response = $this->withToken($current)->patchJson('/api/v1/me/password', [
            'current_password' => 'password',
            'password' => 'newSecret123',
            'password_confirmation' => 'newSecret123',
        ]);

        $this->assertApiEnvelope($response, true)
            ->assertOk()
            ->assertJsonPath('message', 'Password changed. Your other devices have been signed out.');

        $user->refresh();
        $this->assertTrue(Hash::check('newSecret123', $user->password));
        $this->assertSame(['this-phone'], $user->tokens()->pluck('name')->all());
        $this->assertSame(1, $other->tokens()->count());
        $this->assertDatabaseMissing('sessions', ['id' => 'web-1']);
        $this->assertDatabaseHas('sessions', ['id' => 'web-other-user']);

        // The token that made the change keeps working.
        $this->app['auth']->forgetGuards();
        $this->withToken($current)->getJson('/api/v1/me')->assertOk();
    }

    public function test_password_change_rejects_a_wrong_current_password(): void
    {
        $user = User::factory()->create();

        $response = $this->withHeaders($this->bearerFor($user))->patchJson('/api/v1/me/password', [
            'current_password' => 'not-my-password',
            'password' => 'newSecret123',
            'password_confirmation' => 'newSecret123',
        ]);

        $this->assertApiEnvelope($response, false)
            ->assertUnprocessable()
            ->assertJsonPath('errors.current_password.0', 'Your current password is incorrect.');

        $this->assertTrue(Hash::check('password', $user->fresh()->password));
    }

    public function test_password_change_validates_the_new_password(): void
    {
        $user = User::factory()->create();
        $headers = $this->bearerFor($user);

        // Too weak.
        $this->withHeaders($headers)->patchJson('/api/v1/me/password', [
            'current_password' => 'password',
            'password' => 'short',
            'password_confirmation' => 'short',
        ])->assertUnprocessable()->assertJsonValidationErrors('password');

        // Confirmation mismatch.
        $this->withHeaders($headers)->patchJson('/api/v1/me/password', [
            'current_password' => 'password',
            'password' => 'newSecret123',
            'password_confirmation' => 'different123',
        ])->assertUnprocessable()->assertJsonValidationErrors('password');

        // Same as the current one.
        $this->withHeaders($headers)->patchJson('/api/v1/me/password', [
            'current_password' => 'password1',
            'password' => 'password1',
            'password_confirmation' => 'password1',
        ])->assertUnprocessable()->assertJsonValidationErrors('password');
    }

    public function test_password_change_is_rate_limited(): void
    {
        $user = User::factory()->create();
        $headers = $this->bearerFor($user);
        $body = ['current_password' => 'wrong-guess', 'password' => 'newSecret123', 'password_confirmation' => 'newSecret123'];

        for ($i = 0; $i < 5; $i++) {
            $this->withHeaders($headers)->patchJson('/api/v1/me/password', $body)->assertUnprocessable();
        }

        $this->assertApiEnvelope($this->withHeaders($headers)->patchJson('/api/v1/me/password', $body), false)
            ->assertStatus(429);
    }

    public function test_logout_all_revokes_every_token_and_web_session(): void
    {
        config(['session.driver' => 'database']);
        $user = User::factory()->create();
        $current = $user->createToken('this-phone')->plainTextToken;
        $user->createToken('old-tablet');
        $this->insertSession('web-1', $user);

        $response = $this->withToken($current)->postJson('/api/v1/auth/logout-all');

        $this->assertApiEnvelope($response, true)
            ->assertOk()
            ->assertJsonPath('message', 'Logged out of all devices.');

        $this->assertSame(0, $user->tokens()->count());
        $this->assertDatabaseMissing('sessions', ['id' => 'web-1']);

        $this->app['auth']->forgetGuards();
        $this->withToken($current)->getJson('/api/v1/me')->assertUnauthorized();
    }

    public function test_registration_stores_the_name_in_proper_case(): void
    {
        $this->postJson('/api/v1/auth/register', [
            'name' => 'VYOM PATEL',
            'email' => 'vyom@example.com',
            'password' => 'secret123',
            'password_confirmation' => 'secret123',
        ])->assertCreated()->assertJsonPath('data.user.name', 'Vyom Patel');
    }

    private function insertSession(string $id, User $user): void
    {
        DB::table('sessions')->insert([
            'id' => $id,
            'user_id' => $user->id,
            'ip_address' => '127.0.0.1',
            'user_agent' => 'test',
            'payload' => base64_encode(serialize([])),
            'last_activity' => now()->getTimestamp(),
        ]);
    }
}
