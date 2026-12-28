<?php

namespace Tests\Feature\Web;

use App\Enums\UserRole;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AuthTest extends TestCase
{
    use RefreshDatabase;

    public function test_landing_page_renders(): void
    {
        $this->get('/')->assertOk()->assertSee('StudyMate')->assertSee('Get started');
    }

    public function test_login_and_register_pages_render(): void
    {
        $this->get('/login')->assertOk()->assertSee('Welcome back');
        $this->get('/register')->assertOk()->assertSee('Create your account');
    }

    public function test_user_can_register_on_the_website(): void
    {
        $response = $this->post('/register', [
            'name' => 'Asha Patel',
            'email' => 'asha@example.com',
            'password' => 'secret123',
            'password_confirmation' => 'secret123',
            'role' => 'admin', // must be ignored
        ]);

        $response->assertRedirect(route('dashboard'));
        $this->assertAuthenticated('web');

        $user = User::where('email', 'asha@example.com')->firstOrFail();
        $this->assertSame(UserRole::Student, $user->role);
    }

    public function test_registration_validation_errors_redirect_back(): void
    {
        $this->from('/register')
            ->post('/register', ['name' => '', 'email' => 'bad', 'password' => 'x'])
            ->assertRedirect('/register')
            ->assertSessionHasErrors(['name', 'email', 'password']);

        $this->assertGuest('web');
    }

    public function test_student_can_log_in_and_is_sent_to_dashboard(): void
    {
        $user = User::factory()->create(['email' => 'asha@example.com']);

        $this->post('/login', ['email' => 'asha@example.com', 'password' => 'password'])
            ->assertRedirect(route('dashboard'));

        $this->assertAuthenticatedAs($user, 'web');
    }

    public function test_admin_is_sent_to_admin_dashboard_after_login(): void
    {
        User::factory()->admin()->create(['email' => 'boss@example.com']);

        $this->post('/login', ['email' => 'boss@example.com', 'password' => 'password'])
            ->assertRedirect(route('admin.dashboard'));
    }

    public function test_wrong_password_shows_an_error(): void
    {
        User::factory()->create(['email' => 'asha@example.com']);

        $this->from('/login')
            ->post('/login', ['email' => 'asha@example.com', 'password' => 'nope'])
            ->assertRedirect('/login')
            ->assertSessionHasErrors('email');

        $this->assertGuest('web');
    }

    public function test_suspended_user_cannot_log_in(): void
    {
        User::factory()->suspended()->create(['email' => 'asha@example.com']);

        $this->post('/login', ['email' => 'asha@example.com', 'password' => 'password'])
            ->assertRedirect(route('login'))
            ->assertSessionHasErrors('email');

        $this->assertGuest('web');
    }

    public function test_user_can_log_out(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->post('/logout')->assertRedirect(route('home'));

        $this->assertGuest('web');
    }

    public function test_signed_in_user_is_redirected_away_from_guest_pages(): void
    {
        $this->actingAs(User::factory()->create())
            ->get('/login')
            ->assertRedirect(route('dashboard'));
    }
}
