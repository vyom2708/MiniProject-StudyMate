<?php

namespace App\Services\Quizzes;

use App\Models\Question;
use App\Models\Quiz;
use App\Models\QuizAttempt;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

/**
 * Submitting and reading quiz attempts. Scoring happens only here, so the
 * website and the app always get the same result.
 */
class AttemptService
{
    public function __construct(private readonly TopicPerformanceService $performance) {}

    /**
     * Score and save an attempt. Idempotent on client_uuid: sending the same
     * uuid again returns the attempt that was saved first.
     *
     * @param  array<int, int|null>  $answers  question id => selected option (null = skipped)
     * @return array{attempt: QuizAttempt, created: bool}
     */
    public function submit(User $user, Quiz $quiz, string $clientUuid, array $answers, CarbonImmutable $startedAt, int $timeSpentSeconds): array
    {
        return DB::transaction(function () use ($user, $quiz, $clientUuid, $answers, $startedAt, $timeSpentSeconds) {
            // One submission per student at a time: makes the uuid check safe
            // and keeps the topic counters correct when two arrive together.
            User::query()->whereKey($user->id)->lockForUpdate()->first(['id']);

            $attempt = $user->quizAttempts()->where('client_uuid', $clientUuid)->first();

            if ($attempt !== null && $attempt->quiz_id !== $quiz->id) {
                throw new ConflictHttpException('This client_uuid was already used for another quiz.');
            }
            if ($attempt?->isSubmitted()) {
                return ['attempt' => $attempt, 'created' => false];
            }

            $questions = $quiz->questions()->get();

            if (! $quiz->isReady() || $questions->isEmpty()) {
                throw new ConflictHttpException('This quiz is not ready yet.');
            }

            $rows = $questions->map(function (Question $question) use ($answers) {
                $selected = $answers[$question->id] ?? null;

                return [
                    'question_id' => $question->id,
                    'selected_index' => $selected,
                    'is_correct' => $question->isCorrect($selected),
                ];
            });

            $score = $rows->where('is_correct', true)->count();
            $total = $rows->count();
            $now = CarbonImmutable::now();

            $attempt ??= new QuizAttempt(['quiz_id' => $quiz->id, 'client_uuid' => $clientUuid]);
            $attempt->fill([
                'score' => $score,
                'total' => $total,
                'percentage' => round($score / $total * 100, 2),
                'time_spent_seconds' => $timeSpentSeconds,
                // A phone clock can be ahead: never later than the submission.
                'started_at' => $startedAt->min($now)->setTimezone(config('app.timezone')),
                'submitted_at' => $now,
            ])->forceFill(['user_id' => $user->id])->save();

            $attempt->answers()->createMany($rows->all());
            $this->performance->recordAttempt($attempt);

            return ['attempt' => $attempt, 'created' => true];
        });
    }

    /**
     * Submitted attempts, newest first. Pass a quiz for that quiz only.
     *
     * @return LengthAwarePaginator<int, QuizAttempt>
     */
    public function paginate(User $user, ?Quiz $quiz = null, int $perPage = 15): LengthAwarePaginator
    {
        return $user->quizAttempts()
            ->with('quiz.material:id,user_id,title,subject')
            ->whereNotNull('submitted_at')
            ->when($quiz, fn ($query) => $query->where('quiz_id', $quiz->id))
            ->orderByDesc('submitted_at')
            ->orderByDesc('id')
            ->paginate($perPage)
            ->withQueryString();
    }

    /**
     * @return Collection<int, QuizAttempt>
     */
    public function recent(User $user, int $limit = 5): Collection
    {
        return $user->quizAttempts()
            ->with('quiz.material:id,user_id,title,subject')
            ->whereNotNull('submitted_at')
            ->orderByDesc('submitted_at')
            ->orderByDesc('id')
            ->limit($limit)
            ->get();
    }

    /**
     * Correct answers and explanations. Only for submitted attempts.
     */
    public function result(QuizAttempt $attempt): AttemptResult
    {
        if (! $attempt->isSubmitted()) {
            throw new ConflictHttpException('This attempt has not been submitted yet, so there is no result.');
        }

        $attempt->load(['quiz.material:id,user_id,title,subject', 'answers.question.topic']);

        return new AttemptResult($attempt);
    }
}
