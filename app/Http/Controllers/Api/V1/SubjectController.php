<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Services\Materials\MaterialService;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class SubjectController extends Controller
{
    /**
     * Distinct subjects of the user's materials (for filter chips / pickers).
     */
    public function __invoke(Request $request, MaterialService $materials): JsonResponse
    {
        return ApiResponse::success(['subjects' => $materials->subjects($request->user())]);
    }
}
