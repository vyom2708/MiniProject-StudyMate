<?php

namespace App\Services\Quizzes;

use App\Enums\AiGenerationStatus;
use App\Enums\QuizDifficulty;
use App\Exceptions\Ai\AiRequestRejected;
use App\Jobs\GenerateQuiz;
use App\Models\Material;
use App\Models\Quiz;
use App\Models\Topic;
use App\Models\User;
use App\Services\Ai\AiRequestGate;
use App\Services\Ai\Generators\QuizGenerator;
use App\Services\Ai\Generators\TopicExtractor;
use App\Services\Ai\MaterialInput;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Cache;

/**
 * Create, list, retry and delete quizzes (shared by the website and the API).
 */
class QuizService
{
    public function __construct(private readonly AiRequestGate $gate) {}

    /**
     * Start a new quiz. Existing quizzes are never overwritten.
     *
     * @throws AiRequestRejected
     */
    public function create(User $user, Material $material, int $count, QuizDifficulty $difficulty, ?int $topicId = null): Quiz
    {
        $this->gate->ensureMaterialReady($material);

        // The lock stops a double click from starting two quizzes.
        $quiz = Cache::lock('quiz-create-'.$material->id, 10)->get(function () use ($user, $material, $count, $difficulty, $topicId) {
            $running = $material->quizzes()->whereIn('status', [AiGenerationStatus::Pending, AiGenerationStatus::Generating])->get();
            if ($running->contains(fn (Quiz $q) => $q->isInProgress())) {
                return null;
            }

            $this->reserve($user, $material);
            $topic = $topicId !== null ? $material->topics()->findOrFail($topicId) : null;

            $quiz = new Quiz([
                'material_id' => $material->id,
                'topic_id' => $topic?->id,
                'title' => $this->title($material, $topic),
                'difficulty' => $difficulty,
                'requested_count' => $count,
                'question_count' => 0,
            ]);
            $quiz->forceFill(['user_id' => $user->id, 'status' => AiGenerationStatus::Pending])->save();

            return $quiz;
        });

        if (! $quiz instanceof Quiz) {
            throw new AiRequestRejected('A quiz for this material is already being generated.', 409, 'in_progress');
        }

        GenerateQuiz::dispatch($quiz->id);

        return $quiz->refresh();
    }

    /**
     * Run a failed generation again with the same settings.
     *
     * @throws AiRequestRejected
     */
    public function retry(User $user, Quiz $quiz): Quiz
    {
        if ($quiz->isInProgress()) {
            throw new AiRequestRejected('This quiz is already being generated.', 409, 'in_progress');
        }
        if ($quiz->isReady()) {
            throw new AiRequestRejected('This quiz is ready. Generate a new quiz instead.', 409, 'already_ready');
        }

        $material = $quiz->material()->first();
        if ($material === null) {
            throw new AiRequestRejected('The material of this quiz was deleted, so it cannot be generated again.', 409, 'material_not_ready');
        }

        $this->gate->ensureMaterialReady($material);
        $this->reserve($user, $material);

        // Only one of two simultaneous retries gets to change the row.
        $claimed = Quiz::query()
            ->whereKey($quiz->id)
            ->where('status', $quiz->status)
            ->where('updated_at', $quiz->updated_at)
            ->update([
                'status' => AiGenerationStatus::Pending,
                'error_code' => null,
                'error_message' => null,
                'started_at' => null,
                'finished_at' => null,
            ]);

        if ($claimed === 0) {
            throw new AiRequestRejected('This quiz is already being generated.', 409, 'in_progress');
        }

        GenerateQuiz::dispatch($quiz->id);

        return $quiz->refresh();
    }

    /**
     * AI calls a new quiz for this material needs (shown before generating).
     */
    public function estimateCalls(Material $material, MaterialInput $input): int
    {
        $calls = app(QuizGenerator::class)->estimateCalls($input);

        return $material->topics()->exists() ? $calls : $calls + app(TopicExtractor::class)->estimateCalls($input);
    }

    /**
     * Newest first, with material, topic and attempt stats.
     *
     * @param  array{material_id?: ?int, status?: ?string}  $filters
     * @return LengthAwarePaginator<int, Quiz>
     */
    public function paginate(User $user, array $filters = [], int $perPage = 15): LengthAwarePaginator
    {
        return $user->quizzes()
            ->with(['material:id,user_id,title,subject', 'topic'])
            ->withAttemptStats()
            ->when($filters['material_id'] ?? null, fn ($query, $id) => $query->where('material_id', $id))
            ->when($filters['status'] ?? null, fn ($query, $status) => $query->where('status', $status))
            ->latest()
            ->orderByDesc('id')
            ->paginate($perPage)
            ->withQueryString();
    }

    /**
     * @return Collection<int, Quiz>
     */
    public function forMaterial(Material $material): Collection
    {
        return $material->quizzes()->with('topic')->withAttemptStats()->latest()->orderByDesc('id')->get();
    }

    /**
     * Load what the quiz page and GET /quizzes/{id} show.
     */
    public function detail(Quiz $quiz): Quiz
    {
        return Quiz::query()
            ->with(['material:id,user_id,title,subject', 'topic', 'questions.topic'])
            ->withAttemptStats()
            ->findOrFail($quiz->id);
    }

    /**
     * Current statuses of the user's quizzes with these ids (page poller).
     *
     * @param  list<int>  $ids
     * @return array<int, string>
     */
    public function statuses(User $user, array $ids): array
    {
        return $user->quizzes()->whereKey(array_slice($ids, 0, 100))->get()
            ->mapWithKeys(fn (Quiz $q) => [$q->id => $q->currentStatus()->value])
            ->all();
    }

    /**
     * Deletes its questions, attempts and answers too (foreign keys).
     * topic_performance keeps its counters: the student did answer them.
     */
    public function delete(Quiz $quiz): void
    {
        $quiz->delete();
    }

    private function reserve(User $user, Material $material): void
    {
        $this->gate->reserve($user, $material, fn (MaterialInput $input) => $this->estimateCalls($material, $input));
    }

    private function title(Material $material, ?Topic $topic): string
    {
        return mb_substr($topic === null ? $material->title : "{$material->title}: {$topic->name}", 0, 255);
    }
}
