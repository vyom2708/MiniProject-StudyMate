<?php

namespace App\Http\Resources;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Laravel\Sanctum\NewAccessToken;

/**
 * Response body of login/register: the plain-text token (shown only once)
 * plus the authenticated user.
 *
 * @property User $resource
 */
class AuthTokenResource extends JsonResource
{
    public function __construct(User $user, private readonly NewAccessToken $token)
    {
        parent::__construct($user);
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'token' => $this->token->plainTextToken,
            'token_type' => 'Bearer',
            'expires_at' => $this->token->accessToken->expires_at?->toIso8601String(),
            'user' => new UserResource($this->resource),
        ];
    }
}
