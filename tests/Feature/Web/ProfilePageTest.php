<?php

namespace Tests\Feature\Web;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class ProfilePageTest extends TestCase
{
    use RefreshDatabase;

    public function test_guests_are_sent_to_login(): void
    {
        $this->get('/profile')->assertRedirect('/login');
        $this->patch('/profile', ['name' => 'X Y'])->assertRedirect('/login');
        $this->put('/profile/password', [])->assertRedirect('/login');
        $this->post('/profile/logout-all')->assertRedirect('/login');
    }

    public function test_profile_page_renders_and_is_enabled_in_the_sidebar(): void
    {
        $user = User::factory()->create(['name' => 'Asha Patel', 'email' => 'asha@example.com']);
        $user->createToken('phone');

        $this->actingAs($user)->get('/profile')
            ->assertOk()
            ->assertSee('Your details')
            ->assertSee('asha@example.com')
            ->assertSee('Change password')
            ->assertSee('Log out all devices')
            ->assertSee('and 1 app', false)
            ->assertSee('href="'.route('profile.edit').'"', false)
            ->assertSee('aria-current="page"', false);
    }

    public function test_user_can_update_their_name(): void
    {
        $user = User::factory()->create(['name' => 'Old Name']);

        $this->actingAs($user)->patch('/profile', ['name' => 'vyom   patel'])
            ->assertRedirect('/profile')
            ->assertSessionHas('toast.message', 'Profile updated.');

        $this->assertSame('Vyom Patel', $user->fresh()->name);
    }

    public function test_name_is_required(): void
    {
        $user = User::factory()->create(['name' => 'Asha Patel']);

        $this->actingAs($user)->from('/profile')->patch('/profile', ['name' => ''])
            ->assertRedirect('/profile')
            ->assertSessionHasErrors('name');

        $this->assertSame('Asha Patel', $user->fresh()->name);
    }

    public function test_password_change_keeps_this_browser_and_signs_out_the_rest(): void
    {
        config(['session.driver' => 'database']);
        $user = User::factory()->create();
        $user->createToken('phone');
        DB::table('sessions')->insert([
            'id' => 'other-browser', 'user_id' => $user->id, 'ip_address' => '127.0.0.1',
            'user_agent' => 'test', 'payload' => base64_encode(serialize([])), 'last_activity' => now()->getTimestamp(),
        ]);

        $this->actingAs($user)->put('/profile/password', [
            'current_password' => 'password',
            'password' => 'newSecret123',
            'password_confirmation' => 'newSecret123',
        ])->assertRedirect('/profile')->assertSessionHas('toast.type', 'success');

        $user->refresh();
        $this->assertTrue(Hash::check('newSecret123', $user->password));
        $this->assertSame(0, $user->tokens()->count());
        $this->assertDatabaseMissing('sessions', ['id' => 'other-browser']);
        $this->assertAuthenticatedAs($user);
    }

    public function test_password_change_needs_the_current_password(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->from('/profile')->put('/profile/password', [
            'current_password' => 'wrong-password',
            'password' => 'newSecret123',
            'password_confirmation' => 'newSecret123',
        ])->assertRedirect('/profile')->assertSessionHasErrors(['current_password' => 'Your current password is incorrect.']);

        $this->assertTrue(Hash::check('password', $user->fresh()->password));
    }

    public function test_logout_all_devices_signs_out_everywhere(): void
    {
        $user = User::factory()->create();
        $user->createToken('phone');

        $this->actingAs($user)->post('/profile/logout-all')
            ->assertRedirect('/login')
            ->assertSessionHas('status', 'You have been logged out of all devices.');

        $this->assertGuest();
        $this->assertSame(0, $user->tokens()->count());
    }

    public function test_names_are_shown_in_proper_case_with_a_first_name_greeting(): void
    {
        $user = User::factory()->create(['name' => 'VYOM KUMAR PATEL']);

        $this->actingAs($user)->get('/dashboard')
            ->assertOk()
            ->assertSee('Hi, Vyom')
            ->assertSee('Vyom Kumar Patel')
            ->assertDontSee('VYOM');
    }

    public function test_website_registration_stores_the_name_in_proper_case(): void
    {
        $this->post('/register', [
            'name' => 'vyom patel',
            'email' => 'vyom@example.com',
            'password' => 'secret123',
            'password_confirmation' => 'secret123',
        ])->assertRedirect('/dashboard')->assertSessionHas('status', 'Welcome to StudyMate, Vyom!');

        $this->assertDatabaseHas('users', ['email' => 'vyom@example.com', 'name' => 'Vyom Patel']);
    }

    public function test_sidebar_has_one_logo_and_a_collapse_toggle(): void
    {
        $user = User::factory()->create();

        $html = $this->actingAs($user)->get('/dashboard')->assertOk()->getContent();

        $this->assertStringContainsString('Collapse sidebar', $html);
        $this->assertStringContainsString('Expand sidebar', $html);
        $this->assertSame(1, substr_count($html, 'id="sidebar-collapse"'));
        $this->assertSame(1, substr_count($html, 'id="sidebar-expand"'));
    }

    public function test_migration_fixes_existing_all_caps_names(): void
    {
        $caps = User::factory()->create(['name' => 'ASHA PATEL']);
        $mixed = User::factory()->create(['name' => 'Ronan McDonald']);

        $migration = require database_path('migrations/2026_12_21_100000_normalize_user_name_case.php');
        $migration->up();

        $this->assertSame('Asha Patel', $caps->fresh()->name);
        $this->assertSame('Ronan McDonald', $mixed->fresh()->name);
    }
}
