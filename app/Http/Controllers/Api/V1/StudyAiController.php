<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\AiArtifactType;
use App\Enums\AiGenerationStatus;
use App\Exceptions\Ai\AiRequestRejected;
use App\Http\Controllers\Api\V1\Concerns\AnswersAiRequests;
use App\Http\Controllers\Controller;
use App\Http\Requests\Ai\GenerateFlashcardsRequest;
use App\Http\Requests\Ai\GenerateSummaryRequest;
use App\Http\Resources\AiGenerationResource;
use App\Http\Resources\FlashcardResource;
use App\Http\Resources\SummaryResource;
use App\Http\Resources\TopicResource;
use App\Models\AiGeneration;
use App\Models\Material;
use App\Services\Ai\AiGenerationService;
use App\Support\ApiResponse;
use Closure;
use Illuminate\Http\JsonResponse;

/**
 * AI Study Lab per material: summary, flashcards, topics. Ownership is
 * enforced by MaterialPolicy on the routes (404 for anyone else).
 *
 * POST answers: 200 saved result reused (no AI call) · 201 generated ·
 * 202 queued (real queue) · 409 not ready / already running · 429 quota or
 * cooldown · 502/503 the AI failed (data.generation says why).
 */
class StudyAiController extends Controller
{
    use AnswersAiRequests;

    public function __construct(private readonly AiGenerationService $ai) {}

    public function generateSummary(GenerateSummaryRequest $request, Material $material): JsonResponse
    {
        try {
            $outcome = $this->ai->requestSummary($request->user(), $material, $request->regenerate());
        } catch (AiRequestRejected $e) {
            return $this->rejected($e);
        }

        return $this->respond($outcome['generation'], $outcome['started'], 'Summary', fn () => $this->summaryPayload($material));
    }

    public function summary(Material $material): JsonResponse
    {
        return ApiResponse::success($this->summaryPayload($material) + [
            'generation' => AiGenerationResource::make($this->ai->generationFor($material, AiArtifactType::Summary), AiArtifactType::Summary),
        ]);
    }

    public function generateFlashcards(GenerateFlashcardsRequest $request, Material $material): JsonResponse
    {
        try {
            $outcome = $this->ai->requestFlashcards($request->user(), $material, $request->cardCount(), $request->regenerate());
        } catch (AiRequestRejected $e) {
            return $this->rejected($e);
        }

        return $this->respond($outcome['generation'], $outcome['started'], 'Flashcards', fn () => $this->flashcardPayload($material));
    }

    public function flashcards(Material $material): JsonResponse
    {
        return ApiResponse::success($this->flashcardPayload($material) + [
            'generation' => AiGenerationResource::make($this->ai->generationFor($material, AiArtifactType::Flashcards), AiArtifactType::Flashcards),
        ]);
    }

    public function topics(Material $material): JsonResponse
    {
        return ApiResponse::success([
            'topics' => TopicResource::collection($material->topics()->get()),
            'generation' => AiGenerationResource::make($this->ai->generationFor($material, AiArtifactType::Topics), AiArtifactType::Topics),
        ]);
    }

    /**
     * @param  Closure(): array<string, mixed>  $payload
     */
    private function respond(AiGeneration $generation, bool $started, string $label, Closure $payload): JsonResponse
    {
        $data = $payload() + ['generation' => AiGenerationResource::make($generation, $generation->type)];

        if (! $started) {
            return ApiResponse::success($data, "Saved {$this->lower($label)} returned. Send regenerate=1 to replace it.");
        }

        return match ($generation->currentStatus()) {
            AiGenerationStatus::Ready => ApiResponse::success($data, "{$label} generated.", 201),
            AiGenerationStatus::Pending, AiGenerationStatus::Generating => ApiResponse::success($data, "{$label} generation started.", 202),
            AiGenerationStatus::Failed => ApiResponse::failure(
                (string) $generation->currentErrorMessage(),
                $this->statusFor($generation->currentErrorCode()),
                $data,
            ),
        };
    }

    /**
     * @return array{summary: ?SummaryResource}
     */
    private function summaryPayload(Material $material): array
    {
        $summary = $material->summary()->first();

        return ['summary' => $summary !== null ? new SummaryResource($summary) : null];
    }

    /**
     * @return array<string, mixed>
     */
    private function flashcardPayload(Material $material): array
    {
        return [
            'flashcards' => FlashcardResource::collection($material->flashcards()->with('topic')->orderBy('id')->get()),
        ];
    }

    private function lower(string $label): string
    {
        return mb_strtolower($label);
    }
}
