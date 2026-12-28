<?php

namespace App\Http\Controllers\Api\V1\Concerns;

use App\Exceptions\Ai\AiRequestRejected;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;

/**
 * How AI endpoints answer when a generation is refused or fails.
 */
trait AnswersAiRequests
{
    private function rejected(AiRequestRejected $e): JsonResponse
    {
        return ApiResponse::failure($e->getMessage(), $e->status, ['error_code' => $e->errorCode], $e->headers);
    }

    /**
     * HTTP status for a failed generation.
     */
    private function statusFor(?string $errorCode): int
    {
        return match ($errorCode) {
            'malformed_output', 'safety_block', 'provider_error' => 502,
            'material_not_ready' => 409,
            'internal' => 500,
            default => 503,
        };
    }
}
