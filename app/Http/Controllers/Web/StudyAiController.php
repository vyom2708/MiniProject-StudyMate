<?php

namespace App\Http\Controllers\Web;

use App\Enums\AiArtifactType;
use App\Enums\AiGenerationStatus;
use App\Exceptions\Ai\AiRequestRejected;
use App\Http\Controllers\Controller;
use App\Http\Requests\Ai\GenerateFlashcardsRequest;
use App\Http\Requests\Ai\GenerateSummaryRequest;
use App\Http\Requests\Ai\StoreAiReportRequest;
use App\Models\AiGeneration;
use App\Models\Material;
use App\Services\Ai\AiGenerationService;
use App\Services\Ai\AiReportService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;

/**
 * Website actions of the AI Study Lab. Same Form Requests and services as
 * the API; answers are redirects back to the material tab with a toast.
 */
class StudyAiController extends Controller
{
    public function __construct(private readonly AiGenerationService $ai) {}

    public function summary(GenerateSummaryRequest $request, Material $material): RedirectResponse
    {
        try {
            $outcome = $this->ai->requestSummary($request->user(), $material, $request->regenerate());
        } catch (AiRequestRejected $e) {
            return $this->back($material, 'summary', 'error', $e->getMessage());
        }

        return $this->afterStart($material, 'summary', $outcome['generation'], $outcome['started'], 'summary');
    }

    public function flashcards(GenerateFlashcardsRequest $request, Material $material): RedirectResponse
    {
        try {
            $outcome = $this->ai->requestFlashcards($request->user(), $material, $request->cardCount(), $request->regenerate());
        } catch (AiRequestRejected $e) {
            return $this->back($material, 'flashcards', 'error', $e->getMessage());
        }

        return $this->afterStart($material, 'flashcards', $outcome['generation'], $outcome['started'], 'flashcards');
    }

    /**
     * Polled by the material page while a generation is pending/generating.
     */
    public function statuses(Material $material): JsonResponse
    {
        $generations = $this->ai->generationsFor($material);

        return response()->json([
            'statuses' => collect(AiArtifactType::cases())->mapWithKeys(fn (AiArtifactType $type) => [
                $type->value => $generations->get($type->value)?->currentStatus()->value ?? 'none',
            ]),
        ]);
    }

    public function report(StoreAiReportRequest $request, AiReportService $reports): RedirectResponse
    {
        $reports->create(
            $request->user(),
            $request->artifactType(),
            (int) $request->validated('artifact_id'),
            $request->validated('reason'),
        );

        return back()->with('toast', ['type' => 'success', 'message' => 'Thanks for the report. We will review it.']);
    }

    private function afterStart(Material $material, string $tab, AiGeneration $generation, bool $started, string $what): RedirectResponse
    {
        if (! $started) {
            return $this->back($material, $tab, 'info', "Showing your saved {$what}. Use Regenerate to replace it.");
        }

        return match ($generation->currentStatus()) {
            AiGenerationStatus::Ready => $this->back($material, $tab, 'success', ucfirst($what).' ready.'),
            AiGenerationStatus::Pending, AiGenerationStatus::Generating => $this->back($material, $tab, 'info', 'Generating '.$what.'. This page updates when it is done.'),
            AiGenerationStatus::Failed => $this->back($material, $tab, 'error', (string) $generation->currentErrorMessage()),
        };
    }

    private function back(Material $material, string $tab, string $type, string $message): RedirectResponse
    {
        return redirect()->route('materials.show', ['material' => $material, 'tab' => $tab])
            ->with('toast', ['type' => $type, 'message' => $message]);
    }
}
