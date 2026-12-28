<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Ai\StoreAiReportRequest;
use App\Http\Resources\AiReportResource;
use App\Services\Ai\AiQuota;
use App\Services\Ai\AiReportService;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * /api/v1/ai: report wrong AI output, and the student's own AI quota.
 */
class AiController extends Controller
{
    public function report(StoreAiReportRequest $request, AiReportService $reports): JsonResponse
    {
        $report = $reports->create(
            $request->user(),
            $request->artifactType(),
            (int) $request->validated('artifact_id'),
            $request->validated('reason'),
        );

        return ApiResponse::success(['report' => new AiReportResource($report)], 'Thanks, we will review it.', 201);
    }

    public function usage(Request $request, AiQuota $quota): JsonResponse
    {
        return ApiResponse::success(['usage' => $quota->summary($request->user())]);
    }
}
