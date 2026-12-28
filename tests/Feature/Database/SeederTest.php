<?php

namespace Tests\Feature\Database;

use App\Enums\UserRole;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class SeederTest extends TestCase
{
    use RefreshDatabase;

    public function test_seeds_admin_and_demo_student_idempotently(): void
    {
        $this->seed(DatabaseSeeder::class);
        $this->seed(DatabaseSeeder::class);

        $this->assertSame(2, User::count());

        $admin = User::where('email', 'admin@studymate.test')->firstOrFail();
        $student = User::where('email', 'student@studymate.test')->firstOrFail();

        $this->assertSame(UserRole::Admin, $admin->role);
        $this->assertSame(UserRole::Student, $student->role);
        $this->assertTrue(Hash::check('password', $admin->password));
    }

    public function test_does_not_seed_demo_accounts_in_production(): void
    {
        $this->app['env'] = 'production';

        $this->artisan('db:seed', ['--class' => DatabaseSeeder::class, '--force' => true])
            ->expectsOutputToContain('Skipping demo accounts')
            ->assertSuccessful();

        $this->assertSame(0, User::count());
    }
}
