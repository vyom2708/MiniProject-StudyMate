<?php

namespace App\Services\Ai;

use App\Enums\AiArtifactType;
use App\Enums\AiGenerationStatus;
use App\Exceptions\Ai\AiRequestRejected;
use App\Jobs\GenerateFlashcards;
use App\Jobs\GenerateSummary;
use App\Models\AiGeneration;
use App\Models\Flashcard;
use App\Models\Material;
use App\Models\Summary;
use App\Models\Topic;
use App\Models\User;
use App\Services\Ai\Generators\FlashcardGenerator;
use App\Services\Ai\Generators\SummaryGenerator;
use App\Services\Ai\Generators\TopicExtractor;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Collection;

/**
 * Starts AI generations for a material (shared by the website and the API).
 *
 * Order of checks: material ready -> not already running -> saved result
 * reused (no AI call, no quota) -> AI configured -> quota and cooldown.
 * Then the generation row is set to pending and the job is dispatched
 * (it finishes before this returns with QUEUE_CONNECTION=sync).
 */
class AiGenerationService
{
    public function __construct(
        private readonly AiRequestGate $gate,
        private readonly AiArtifactStore $store,
    ) {}

    /**
     * @return array{generation: AiGeneration, started: bool}
     *
     * @throws AiRequestRejected
     */
    public function requestSummary(User $user, Material $material, bool $regenerate = false): array
    {
        return $this->start($user, $material, AiArtifactType::Summary, null, $regenerate, function (MaterialInput $input) {
            return app(SummaryGenerator::class)->estimateCalls($input);
        });
    }

    /**
     * @return array{generation: AiGeneration, started: bool}
     *
     * @throws AiRequestRejected
     */
    public function requestFlashcards(User $user, Material $material, int $count, bool $regenerate = false): array
    {
        return $this->start($user, $material, AiArtifactType::Flashcards, ['count' => $count], $regenerate, function (MaterialInput $input) use ($material) {
            $calls = app(FlashcardGenerator::class)->estimateCalls($input);

            return $material->topics()->exists() ? $calls : $calls + app(TopicExtractor::class)->estimateCalls($input);
        });
    }

    /**
     * Generation rows of a material keyed by type value ("summary", ...).
     *
     * @return Collection<string, AiGeneration>
     */
    public function generationsFor(Material $material): Collection
    {
        return $material->aiGenerations()->get()->keyBy(fn (AiGeneration $g) => $g->type->value);
    }

    public function generationFor(Material $material, AiArtifactType $type): ?AiGeneration
    {
        return $material->aiGenerations()->where('type', $type)->first();
    }

    /**
     * Saved AI content of a material for the detail page.
     *
     * @return array{summary: ?Summary, flashcards: Collection<int, Flashcard>, topics: Collection<int, Topic>, generations: Collection<string, AiGeneration>}
     */
    public function contentFor(Material $material): array
    {
        return [
            'summary' => $material->summary()->first(),
            'flashcards' => $material->flashcards()->with('topic')->orderBy('id')->get(),
            'topics' => $material->topics()->get(),
            'generations' => $this->generationsFor($material),
        ];
    }

    public function hasContent(Material $material, AiArtifactType $type): bool
    {
        return match ($type) {
            AiArtifactType::Summary => $material->summary()->exists(),
            AiArtifactType::Flashcards => $material->flashcards()->exists(),
            AiArtifactType::Topics => $material->topics()->exists(),
        };
    }

    /**
     * @param  array<string, mixed>|null  $options
     * @param  callable(MaterialInput): int  $estimate
     * @return array{generation: AiGeneration, started: bool}
     */
    private function start(User $user, Material $material, AiArtifactType $type, ?array $options, bool $regenerate, callable $estimate): array
    {
        $this->gate->ensureMaterialReady($material);

        $generation = $this->generationFor($material, $type);
        $label = strtolower($type->label());

        if ($generation?->isInProgress()) {
            throw new AiRequestRejected("The {$label} for this material is already being generated.", 409, 'in_progress');
        }

        if (! $regenerate && $this->hasContent($material, $type)) {
            if ($generation === null) {
                // Content saved without a status row (older data): record it as ready.
                $generation = $this->store->row($material, $user, $type);
                $generation->forceFill(['status' => AiGenerationStatus::Ready])->save();
            }

            return ['generation' => $generation, 'started' => false];
        }

        $this->gate->reserve($user, $material, $estimate);

        $generation ??= $this->store->row($material, $user, $type);
        $generation->forceFill([
            'status' => AiGenerationStatus::Pending,
            'options' => $options,
            'error_code' => null,
            'error_message' => null,
            'started_at' => null,
            'finished_at' => null,
        ]);

        try {
            $generation->save();
        } catch (UniqueConstraintViolationException) {
            // Two requests at the same moment: the other one won.
            throw new AiRequestRejected("The {$label} for this material is already being generated.", 409, 'in_progress');
        }

        match ($type) {
            AiArtifactType::Summary => GenerateSummary::dispatch($generation->id),
            AiArtifactType::Flashcards => GenerateFlashcards::dispatch($generation->id),
            AiArtifactType::Topics => null,
        };

        return ['generation' => $generation->refresh(), 'started' => true];
    }
}
