<?php

namespace App\Services\Quizzes;

use App\Enums\AnswerStatus;
use App\Models\AttemptAnswer;
use App\Models\QuizAttempt;
use App\Models\Topic;
use Illuminate\Support\Collection;

/**
 * Read model of a submitted attempt: answers in question order, counts per
 * outcome and the topic breakdown. Used by the result page and the API.
 */
final readonly class AttemptResult
{
    /** @var Collection<int, AttemptAnswer> */
    public Collection $answers;

    /** @var array{correct: int, incorrect: int, skipped: int} */
    public array $counts;

    /** @var Collection<int, array{topic: ?Topic, correct: int, total: int, percentage: float}> */
    public Collection $topics;

    /**
     * @param  QuizAttempt  $attempt  With quiz.material and answers.question.topic loaded
     */
    public function __construct(public QuizAttempt $attempt)
    {
        $this->answers = $attempt->answers->sortBy(fn (AttemptAnswer $a) => $a->question->position)->values()->toBase();

        $count = fn (AnswerStatus $status) => $this->answers->filter(fn (AttemptAnswer $a) => $a->status() === $status)->count();
        $this->counts = [
            'correct' => $count(AnswerStatus::Correct),
            'incorrect' => $count(AnswerStatus::Incorrect),
            'skipped' => $count(AnswerStatus::Skipped),
        ];

        $this->topics = $this->answers
            ->groupBy(fn (AttemptAnswer $a) => $a->question->topic_id ?? 0)
            ->map(function (Collection $answers) {
                $correct = $answers->where('is_correct', true)->count();

                return [
                    'topic' => $answers->first()->question->topic,
                    'correct' => $correct,
                    'total' => $answers->count(),
                    'percentage' => round($correct / $answers->count() * 100, 2),
                ];
            })
            ->values();
    }
}
