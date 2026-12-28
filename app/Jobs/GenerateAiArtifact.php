<?php

namespace App\Jobs;

use App\Enums\AiGenerationStatus;
use App\Enums\MaterialStatus;
use App\Exceptions\Ai\AiException;
use App\Models\AiGeneration;
use App\Models\Material;
use App\Models\User;
use App\Services\Ai\AiArtifactStore;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\Middleware\WithoutOverlapping;
use Throwable;

/**
 * Base for the AI generation jobs: pending -> generating -> ready | failed.
 *
 * Runs inline with QUEUE_CONNECTION=sync (the default) and in the background
 * with a real queue. It never throws: every failure ends as "failed" with a
 * student-facing message, and the material itself is never touched.
 */
abstract class GenerateAiArtifact implements ShouldQueue
{
    use Queueable;

    /** Retries happen inside (provider backoff, one malformed-output retry). */
    public int $tries = 1;

    public int $timeout;

    public function __construct(public int $generationId)
    {
        $this->timeout = (int) config('studymate.ai.job_timeout', 600);
    }

    /**
     * @return array<int, object>
     */
    public function middleware(): array
    {
        return [(new WithoutOverlapping('ai-generation-'.$this->generationId))
            ->dontRelease()
            // A killed worker/request must not block the next try for a day.
            ->expireAfter($this->timeout + 60)];
    }

    public function handle(AiArtifactStore $store): void
    {
        $generation = AiGeneration::query()->with(['material', 'user'])->find($this->generationId);

        if ($generation === null || $generation->status !== AiGenerationStatus::Pending) {
            return; // Deleted, or already handled (duplicate dispatch).
        }

        // With the sync queue this runs inside the web request: don't let PHP's
        // max_execution_time kill a long map-reduce half-way.
        if (function_exists('set_time_limit')) {
            @set_time_limit($this->timeout + 30);
        }

        $generation->forceFill([
            'status' => AiGenerationStatus::Generating,
            'started_at' => now(),
            'error_code' => null,
            'error_message' => null,
        ])->save();

        $material = $generation->material;

        if ($material === null || $material->status !== MaterialStatus::Ready || trim((string) $material->extracted_text) === '') {
            $store->markFailed($generation, 'material_not_ready', 'This material has no text the AI can use.');

            return;
        }

        try {
            $this->generate($generation, $material, $generation->user, $store);
        } catch (AiException $e) {
            $store->markFailed($generation, $e->errorCode(), $e->getMessage());
        } catch (Throwable $e) {
            report($e);
            $store->markFailed($generation, 'internal', 'Something went wrong while generating. Please try again.');
        }
    }

    /**
     * Called by a queue worker if the job dies outside handle() (timeout, memory).
     */
    public function failed(?Throwable $e): void
    {
        $generation = AiGeneration::query()->find($this->generationId);

        if ($generation !== null && $generation->status->isInProgress()) {
            app(AiArtifactStore::class)->markFailed($generation, 'timeout', 'Generation took too long. Please try again.');
        }
    }

    /**
     * @throws AiException
     */
    abstract protected function generate(AiGeneration $generation, Material $material, User $user, AiArtifactStore $store): void;
}
