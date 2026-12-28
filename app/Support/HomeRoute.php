<?php

namespace App\Support;

use App\Models\User;

/**
 * Where a signed-in user lands on the website (after login, register, or when
 * visiting a guest-only page while signed in).
 */
final class HomeRoute
{
    public static function for(?User $user): string
    {
        return $user?->isAdmin() ? route('admin.dashboard') : route('dashboard');
    }
}
