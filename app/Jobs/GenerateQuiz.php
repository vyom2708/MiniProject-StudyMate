<?php

namespace App\Jobs;

use App\Enums\AiGenerationStatus;
use App\Enums\MaterialStatus;
use App\Exceptions\Ai\AiException;
use App\Models\Quiz;
use App\Services\Ai\AiArtifactStore;
use App\Services\Ai\Generators\QuizGenerator;
use App\Services\Ai\Generators\TopicExtractor;
use App\Services\Ai\MaterialInput;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\Middleware\WithoutOverlapping;
use Throwable;

/**
 * Writes the questions of one quiz: pending -> generating -> ready | failed.
 * Same rules as GenerateAiArtifact (never throws, always ends ready or
 * failed), but the status lives on the quiz because every generation is a new
 * quiz. Extracts the material's topics first if no AI run has done that yet.
 */
class GenerateQuiz implements ShouldQueue
{
    use Queueable;

    /** Retries happen inside (provider backoff, one malformed-output retry). */
    public int $tries = 1;

    public int $timeout;

    public function __construct(public int $quizId)
    {
        $this->timeout = (int) config('studymate.ai.job_timeout', 600);
    }

    /**
     * @return array<int, object>
     */
    public function middleware(): array
    {
        return [(new WithoutOverlapping('quiz-generation-'.$this->quizId))
            ->dontRelease()
            ->expireAfter($this->timeout + 60)];
    }

    public function handle(AiArtifactStore $store): void
    {
        $quiz = Quiz::query()->with(['material', 'user', 'topic'])->find($this->quizId);

        if ($quiz === null || $quiz->status !== AiGenerationStatus::Pending) {
            return; // Deleted, or already handled (duplicate dispatch).
        }

        // With the sync queue this runs inside the web request.
        if (function_exists('set_time_limit')) {
            @set_time_limit($this->timeout + 30);
        }

        $quiz->forceFill([
            'status' => AiGenerationStatus::Generating,
            'started_at' => now(),
            'error_code' => null,
            'error_message' => null,
        ])->save();

        $material = $quiz->material;

        if ($material === null || $material->status !== MaterialStatus::Ready || trim((string) $material->extracted_text) === '') {
            $store->markFailed($quiz, 'material_not_ready', 'This material has no text the AI can use.');

            return;
        }

        try {
            $input = MaterialInput::fromMaterial($material);
            $topics = $material->topics()->pluck('name')->all();
            $topicCalls = 0;

            if ($topics === []) {
                $extracted = app(TopicExtractor::class)->extract($material, $quiz->user, $input);
                $store->saveTopics($material, $quiz->user, $extracted['topics'], $extracted['meta']);
                $topics = $extracted['topics'];
                $topicCalls = $extracted['meta']->calls;
            }

            $result = app(QuizGenerator::class)->generate(
                $material,
                $quiz->user,
                $input,
                $quiz->requested_count ?? (int) config('studymate.quiz.default', 10),
                $quiz->difficulty,
                $topics,
                $quiz->topic?->name,
            );

            $store->saveQuiz($quiz, $material, $quiz->user, $result['questions'], $result['meta'], $topicCalls);
        } catch (AiException $e) {
            $store->markFailed($quiz, $e->errorCode(), $e->getMessage());
        } catch (Throwable $e) {
            report($e);
            $store->markFailed($quiz, 'internal', 'Something went wrong while generating. Please try again.');
        }
    }

    /**
     * Called by a queue worker if the job dies outside handle() (timeout, memory).
     */
    public function failed(?Throwable $e): void
    {
        $quiz = Quiz::query()->find($this->quizId);

        if ($quiz !== null && $quiz->status->isInProgress()) {
            app(AiArtifactStore::class)->markFailed($quiz, 'timeout', 'Generation took too long. Please try again.');
        }
    }
}
