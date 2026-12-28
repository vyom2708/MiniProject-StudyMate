<?php

namespace App\Services\Account;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Laravel\Sanctum\PersonalAccessToken;

/**
 * The signed-in user's own account: name, password and signed-in devices.
 * Shared by the website (session) and the REST API (Sanctum tokens).
 *
 * "Devices" are the user's API tokens (one per app install) plus their
 * website sessions (database session driver).
 */
class ProfileService
{
    /**
     * @param  array{name: string}  $data  Already validated and normalised.
     */
    public function updateProfile(User $user, array $data): User
    {
        $user->update(['name' => $data['name']]);

        return $user;
    }

    /**
     * Set a new password and sign out every other device. The device making
     * the change stays signed in: pass its API token, or its session id.
     */
    public function changePassword(
        User $user,
        string $newPassword,
        ?PersonalAccessToken $keepToken = null,
        ?string $keepSessionId = null,
    ): void {
        DB::transaction(function () use ($user, $newPassword, $keepToken) {
            $user->forceFill([
                'password' => $newPassword,
                // Invalidates "remember me" cookies on other browsers.
                'remember_token' => Str::random(60),
            ])->save();

            $user->tokens()
                ->when($keepToken, fn ($query) => $query->whereKeyNot($keepToken->getKey()))
                ->delete();
        });

        $this->deleteWebSessions($user, except: $keepSessionId);
    }

    /**
     * Sign out everywhere: every API token and every website session,
     * including the device that asked.
     */
    public function logoutEverywhere(User $user): void
    {
        DB::transaction(function () use ($user) {
            $user->tokens()->delete();
            $user->forceFill(['remember_token' => Str::random(60)])->save();
        });

        $this->deleteWebSessions($user);
    }

    /**
     * Number of apps/devices signed in with an API token (expired ones excluded).
     */
    public function activeTokenCount(User $user): int
    {
        return $user->tokens()
            ->where(fn ($query) => $query->whereNull('expires_at')->orWhere('expires_at', '>', now()))
            ->count();
    }

    /**
     * Number of website sessions (browsers) signed in, or null when the
     * session driver cannot tell (anything but the database driver).
     */
    public function webSessionCount(User $user): ?int
    {
        if (config('session.driver') !== 'database') {
            return null;
        }

        return DB::connection(config('session.connection'))
            ->table(config('session.table', 'sessions'))
            ->where('user_id', $user->getKey())
            ->count();
    }

    /**
     * Website sessions only exist as rows with the database session driver.
     * With other drivers there is nothing to look up per user.
     */
    private function deleteWebSessions(User $user, ?string $except = null): void
    {
        if (config('session.driver') !== 'database') {
            return;
        }

        DB::connection(config('session.connection'))
            ->table(config('session.table', 'sessions'))
            ->where('user_id', $user->getKey())
            ->when($except, fn ($query) => $query->where('id', '!=', $except))
            ->delete();
    }
}
