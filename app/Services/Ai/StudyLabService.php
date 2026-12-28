<?php

namespace App\Services\Ai;

use App\Enums\AiArtifactType;
use App\Enums\AiGenerationStatus;
use App\Models\AiGeneration;
use App\Models\User;
use Illuminate\Support\Collection;

/**
 * Everything the student has generated: summaries and flashcard sets with
 * the material they come from.
 */
class StudyLabService
{
    /**
     * @return array{summaries: Collection<int, AiGeneration>, flashcard_sets: Collection<int, AiGeneration>, in_progress: int, failed: int}
     */
    public function overviewFor(User $user): array
    {
        $generations = $user->aiGenerations()
            ->whereIn('type', [AiArtifactType::Summary, AiArtifactType::Flashcards])
            ->with(['material' => fn ($q) => $q->select(['id', 'user_id', 'title', 'subject', 'status'])->withCount('flashcards')])
            ->orderByDesc('generated_at')
            ->orderByDesc('id')
            ->get();

        // Content exists once a generation succeeded (even if a later regeneration failed).
        $withContent = $generations->filter(fn (AiGeneration $g) => $g->generated_at !== null && $g->material !== null);

        return [
            'summaries' => $withContent->filter(fn (AiGeneration $g) => $g->type === AiArtifactType::Summary)->values(),
            'flashcard_sets' => $withContent->filter(fn (AiGeneration $g) => $g->type === AiArtifactType::Flashcards && $g->material->flashcards_count > 0)->values(),
            'in_progress' => $generations->filter(fn (AiGeneration $g) => $g->isInProgress())->count(),
            'failed' => $generations->filter(fn (AiGeneration $g) => $g->currentStatus() === AiGenerationStatus::Failed && $g->generated_at === null)->count(),
        ];
    }
}
