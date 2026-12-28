<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\LoginRequest;
use App\Http\Requests\Auth\RegisterRequest;
use App\Http\Resources\AuthTokenResource;
use App\Services\Account\ProfileService;
use App\Services\Auth\AuthService;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AuthController extends Controller
{
    public function __construct(private readonly AuthService $auth) {}

    public function register(RegisterRequest $request): JsonResponse
    {
        $user = $this->auth->register($request->validated());
        $token = $this->auth->issueApiToken($user, $request->deviceName());

        return ApiResponse::success(new AuthTokenResource($user, $token), 'Account created.', 201);
    }

    public function login(LoginRequest $request): JsonResponse
    {
        $user = $this->auth->attemptLogin($request->validated('email'), $request->validated('password'));
        $token = $this->auth->issueApiToken($user, $request->deviceName());

        return ApiResponse::success(new AuthTokenResource($user, $token), 'Logged in.');
    }

    public function logout(Request $request): JsonResponse
    {
        $this->auth->revokeCurrentToken($request->user());

        return ApiResponse::success(message: 'Logged out.');
    }

    /**
     * Sign out every device: all API tokens (this one included) and all
     * website sessions.
     */
    public function logoutAll(Request $request, ProfileService $profile): JsonResponse
    {
        $profile->logoutEverywhere($request->user());

        return ApiResponse::success(message: 'Logged out of all devices.');
    }
}
