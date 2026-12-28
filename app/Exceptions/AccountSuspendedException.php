<?php

namespace App\Exceptions;

use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use RuntimeException;

/**
 * Thrown when a suspended account tries to sign in or use an existing
 * session/token. API: 403 envelope. Web: back to the login form with an error.
 */
class AccountSuspendedException extends RuntimeException
{
    public function __construct(string $message = 'Your account has been suspended. Please contact support.')
    {
        parent::__construct($message);
    }

    public function render(Request $request): JsonResponse|RedirectResponse
    {
        if ($request->is('api/*') || $request->expectsJson()) {
            return ApiResponse::error($this->getMessage(), 403);
        }

        return redirect()
            ->route('login')
            ->withInput($request->only('email'))
            ->withErrors(['email' => $this->getMessage()]);
    }
}
