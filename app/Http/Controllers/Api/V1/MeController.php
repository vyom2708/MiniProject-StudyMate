<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Account\UpdatePasswordRequest;
use App\Http\Requests\Account\UpdateProfileRequest;
use App\Http\Resources\UserResource;
use App\Services\Account\ProfileService;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Laravel\Sanctum\PersonalAccessToken;

/**
 * /api/v1/me: the token owner's own profile.
 */
class MeController extends Controller
{
    public function __construct(private readonly ProfileService $profile) {}

    public function show(Request $request): JsonResponse
    {
        return ApiResponse::success(['user' => new UserResource($request->user())]);
    }

    public function update(UpdateProfileRequest $request): JsonResponse
    {
        $user = $this->profile->updateProfile($request->user(), $request->validated());

        return ApiResponse::success(['user' => new UserResource($user)], 'Profile updated.');
    }

    /**
     * New password; every other token and website session is revoked, the
     * token making this request keeps working.
     */
    public function password(UpdatePasswordRequest $request): JsonResponse
    {
        $user = $request->user();
        $token = $user->currentAccessToken();

        $this->profile->changePassword(
            $user,
            $request->validated('password'),
            keepToken: $token instanceof PersonalAccessToken ? $token : null,
        );

        return ApiResponse::success(message: 'Password changed. Your other devices have been signed out.');
    }
}
