<?php

namespace App\Services\Auth;

use App\Exceptions\AccountSuspendedException;
use App\Models\User;
use Illuminate\Auth\Events\Registered;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;
use Laravel\Sanctum\NewAccessToken;
use Laravel\Sanctum\PersonalAccessToken;

/**
 * Account and credential logic shared by the website (session) and the
 * REST API (Sanctum tokens). Controllers handle only HTTP concerns.
 */
class AuthService
{
    /**
     * Create a new student account. Only name, email and password are read;
     * role and status always come from the server-side defaults.
     *
     * @param  array{name: string, email: string, password: string}  $data
     */
    public function register(array $data): User
    {
        $user = User::create([
            'name' => $data['name'],
            'email' => $data['email'],
            'password' => $data['password'],
        ]);

        event(new Registered($user));

        return $user->refresh();
    }

    /**
     * Verify credentials and record the login.
     *
     * @throws ValidationException when the email/password pair is wrong
     * @throws AccountSuspendedException when the account is suspended
     */
    public function attemptLogin(string $email, string $password): User
    {
        $user = User::query()->where('email', $email)->first();

        if ($user === null || ! Hash::check($password, $user->password)) {
            throw ValidationException::withMessages([
                'email' => __('auth.failed'),
            ]);
        }

        if ($user->isSuspended()) {
            throw new AccountSuspendedException;
        }

        $attributes = ['last_login_at' => now()];

        if (Hash::needsRehash($user->password)) {
            $attributes['password'] = $password;
        }

        $user->forceFill($attributes)->save();

        return $user;
    }

    /**
     * Issue a personal access token for the mobile app. Each device gets its
     * own token so it can be revoked independently.
     */
    public function issueApiToken(User $user, string $deviceName): NewAccessToken
    {
        $days = config('studymate.api_token_expiration_days');

        return $user->createToken(
            name: $deviceName,
            abilities: ['*'],
            expiresAt: $days ? now()->addDays($days) : null,
        );
    }

    /**
     * Revoke the token used for the current API request.
     */
    public function revokeCurrentToken(User $user): void
    {
        $token = $user->currentAccessToken();

        if ($token instanceof PersonalAccessToken) {
            $token->delete();
        }
    }
}
