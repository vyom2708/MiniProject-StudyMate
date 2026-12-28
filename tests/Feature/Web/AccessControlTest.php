<?php

namespace Tests\Feature\Web;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AccessControlTest extends TestCase
{
    use RefreshDatabase;

    public function test_guests_are_redirected_to_login(): void
    {
        $this->get('/dashboard')->assertRedirect(route('login'));
        $this->get('/admin')->assertRedirect(route('login'));
    }

    public function test_student_sees_their_dashboard(): void
    {
        $this->actingAs(User::factory()->create(['name' => 'Asha Patel']))
            ->get('/dashboard')
            ->assertOk()
            ->assertSee('Hi, Asha')
            ->assertSee('Your library is empty')
            ->assertDontSee('href="'.route('admin.dashboard').'"', false);
    }

    public function test_student_cannot_open_admin_area(): void
    {
        $this->actingAs(User::factory()->create())
            ->get('/admin')
            ->assertForbidden();
    }

    public function test_admin_can_open_admin_area(): void
    {
        $this->actingAs(User::factory()->admin()->create())
            ->get('/admin')
            ->assertOk()
            ->assertSee('Admin overview');
    }

    public function test_suspended_user_with_a_session_is_logged_out(): void
    {
        $this->actingAs(User::factory()->suspended()->create())
            ->get('/dashboard')
            ->assertRedirect(route('login'))
            ->assertSessionHasErrors('email');

        $this->assertGuest('web');
    }
}
