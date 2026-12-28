<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Http\Requests\Account\UpdatePasswordRequest;
use App\Http\Requests\Account\UpdateProfileRequest;
use App\Services\Account\ProfileService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

/**
 * The signed-in user's profile page: name, password, sign out everywhere.
 */
class ProfileController extends Controller
{
    public function __construct(private readonly ProfileService $profile) {}

    public function edit(Request $request): View
    {
        return view('profile.edit', [
            'user' => $request->user(),
            'appSessions' => $this->profile->activeTokenCount($request->user()),
            // At least this browser, even before its session row is first written.
            'browserSessions' => max(1, $this->profile->webSessionCount($request->user()) ?? 1),
        ]);
    }

    public function update(UpdateProfileRequest $request): RedirectResponse
    {
        $this->profile->updateProfile($request->user(), $request->validated());

        return redirect()->route('profile.edit')
            ->with('toast', ['type' => 'success', 'message' => 'Profile updated.']);
    }

    /**
     * New password. This browser stays signed in; every other session and
     * every app token is signed out.
     */
    public function password(UpdatePasswordRequest $request): RedirectResponse
    {
        $this->profile->changePassword(
            $request->user(),
            $request->validated('password'),
            keepSessionId: $request->session()->getId(),
        );

        $request->session()->regenerate();

        return redirect()->route('profile.edit')
            ->with('toast', ['type' => 'success', 'message' => 'Password changed. Your other devices have been signed out.']);
    }

    /**
     * Sign out everywhere, this browser included.
     */
    public function logoutAll(Request $request): RedirectResponse
    {
        $this->profile->logoutEverywhere($request->user());

        Auth::guard('web')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login')->with('status', 'You have been logged out of all devices.');
    }
}
