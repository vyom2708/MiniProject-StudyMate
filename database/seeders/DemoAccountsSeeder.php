<?php

namespace Database\Seeders;

use App\Enums\UserRole;
use App\Enums\UserStatus;
use App\Models\User;
use Illuminate\Database\Seeder;

/**
 * Creates the local admin and demo student accounts. Safe to run repeatedly
 * (matches on email). Refuses to run in production, because these accounts
 * use a publicly known password.
 */
class DemoAccountsSeeder extends Seeder
{
    public const ADMIN_EMAIL = 'admin@studymate.test';

    public const STUDENT_EMAIL = 'student@studymate.test';

    public const PASSWORD = 'password';

    public function run(): void
    {
        if (app()->isProduction()) {
            $this->command?->warn('Skipping demo accounts: they must never exist in production.');

            return;
        }

        $this->upsertUser('StudyMate Admin', self::ADMIN_EMAIL, UserRole::Admin);
        $this->upsertUser('Demo Student', self::STUDENT_EMAIL, UserRole::Student);

        $this->command?->info('Demo accounts ready: '.self::ADMIN_EMAIL.' / '.self::STUDENT_EMAIL.' (password: '.self::PASSWORD.')');
    }

    private function upsertUser(string $name, string $email, UserRole $role): void
    {
        $user = User::query()->firstOrNew(['email' => $email]);

        // role/status are not mass assignable by design, so set them explicitly.
        $user->forceFill([
            'name' => $name,
            'password' => self::PASSWORD,
            'role' => $role,
            'status' => UserStatus::Active,
            'email_verified_at' => $user->email_verified_at ?? now(),
        ])->save();
    }
}
