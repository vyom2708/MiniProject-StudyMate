<?php

namespace App\Services\Quizzes;

use App\Models\AttemptAnswer;
use App\Models\QuizAttempt;
use App\Models\TopicPerformance;

/**
 * Keeps topic_performance up to date after a submitted attempt. Counters
 * only: `level` and recommendations belong to the adaptive engine (Milestone 5).
 *
 * A skipped question counts as attempted and not correct, exactly like in the
 * attempt's score. Questions whose topic was deleted are ignored.
 */
class TopicPerformanceService
{
    /**
     * Call once per attempt, inside the submit transaction.
     */
    public function recordAttempt(QuizAttempt $attempt): void
    {
        $byTopic = $attempt->answers()->with('question:id,topic_id')->get()
            ->filter(fn (AttemptAnswer $a) => $a->question->topic_id !== null)
            ->groupBy(fn (AttemptAnswer $a) => $a->question->topic_id);

        foreach ($byTopic as $topicId => $answers) {
            $performance = TopicPerformance::query()
                ->where('user_id', $attempt->user_id)
                ->where('topic_id', $topicId)
                ->first();

            if ($performance === null) {
                $performance = new TopicPerformance(['topic_id' => $topicId, 'attempted' => 0, 'correct' => 0]);
                $performance->forceFill(['user_id' => $attempt->user_id]);
            }

            $attempted = $performance->attempted + $answers->count();
            $correct = $performance->correct + $answers->where('is_correct', true)->count();

            $performance->fill([
                'attempted' => $attempted,
                'correct' => $correct,
                'overall_accuracy' => round($correct / $attempted * 100, 2),
                'recent_accuracy' => $this->recentAccuracy($attempt->user_id, (int) $topicId),
                'last_attempted_at' => $attempt->submitted_at,
            ])->save();
        }
    }

    /**
     * Accuracy over the student's last N answers on a topic, newest first.
     */
    private function recentAccuracy(int $userId, int $topicId): float
    {
        $recent = AttemptAnswer::query()
            ->join('quiz_attempts', 'quiz_attempts.id', '=', 'attempt_answers.quiz_attempt_id')
            ->join('questions', 'questions.id', '=', 'attempt_answers.question_id')
            ->where('quiz_attempts.user_id', $userId)
            ->whereNotNull('quiz_attempts.submitted_at')
            ->where('questions.topic_id', $topicId)
            ->orderByDesc('quiz_attempts.submitted_at')
            ->orderByDesc('quiz_attempts.id')
            ->orderByDesc('questions.position')
            ->limit(max(1, (int) config('studymate.quiz.recent_answers', 20)))
            ->pluck('attempt_answers.is_correct');

        return $recent->isEmpty() ? 0.0 : round($recent->filter()->count() / $recent->count() * 100, 2);
    }
}
