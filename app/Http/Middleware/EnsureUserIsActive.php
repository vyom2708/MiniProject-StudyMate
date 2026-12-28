<?php

namespace App\Http\Middleware;

use App\Exceptions\AccountSuspendedException;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Blocks suspended accounts that still hold a valid session or API token.
 * On the website the session is also ended.
 *
 * Usage: ->middleware('active') after an auth middleware.
 */
class EnsureUserIsActive
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user !== null && $user->isSuspended()) {
            if ($request->hasSession()) {
                Auth::guard('web')->logout();
                $request->session()->invalidate();
                $request->session()->regenerateToken();
            }

            throw new AccountSuspendedException;
        }

        return $next($request);
    }
}
