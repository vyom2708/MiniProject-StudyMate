<?php

namespace Tests\Feature\Quizzes;

use App\Models\AttemptAnswer;
use App\Models\Question;
use App\Models\Quiz;
use App\Models\QuizAttempt;
use App\Models\Topic;
use App\Models\TopicPerformance;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/**
 * Submitting attempts, scoring, results, history and answer secrecy.
 */
class AttemptApiTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    private Topic $cells;

    private Quiz $quiz;

    protected function setUp(): void
    {
        parent::setUp();
        $this->user = User::factory()->create();
        $this->cells = Topic::factory()->for($this->user)->create(['name' => 'Cells']);
        // Correct answer: option 2 in every question.
        $this->quiz = Quiz::factory()->withQuestions(4, $this->cells, 2)->for($this->user)->create();
    }

    /**
     * @param  list<int|null>  $selected  One entry per question, in order
     */
    private function body(array $selected, array $override = [], ?Quiz $quiz = null): array
    {
        $ids = ($quiz ?? $this->quiz)->questions()->pluck('id');

        return $override + [
            'client_uuid' => (string) Str::uuid(),
            'answers' => array_map(fn ($s, $i) => ['question_id' => $ids[$i], 'selected_index' => $s], $selected, array_keys($selected)),
            'started_at' => now()->subMinutes(3)->toIso8601String(),
            'time_spent_seconds' => 180,
        ];
    }

    private function submit(array $body, ?Quiz $quiz = null): TestResponse
    {
        return $this->withHeaders($this->bearerFor($this->user))
            ->postJson('/api/v1/quizzes/'.($quiz ?? $this->quiz)->id.'/attempts', $body);
    }

    public function test_scores_all_correct_all_wrong_skipped_and_mixed(): void
    {
        foreach ([
            'all correct' => [[2, 2, 2, 2], 4, 100, [4, 0, 0]],
            'all wrong' => [[0, 1, 3, 0], 0, 0, [0, 4, 0]],
            'all skipped' => [[null, null, null, null], 0, 0, [0, 0, 4]],
            'nothing sent' => [[], 0, 0, [0, 0, 4]],
            'mixed' => [[2, 0, null, 2], 2, 50, [2, 1, 1]],
        ] as $case => [$selected, $score, $percentage, [$correct, $incorrect, $skipped]]) {
            $data = $this->assertApiEnvelope($this->submit($this->body($selected)), true)->assertCreated()->json('data.attempt');

            $this->assertSame([$score, 4, $percentage], [$data['score'], $data['total'], (int) $data['percentage']], $case);
            $this->assertSame([$correct, $incorrect, $skipped], [$data['correct_count'], $data['incorrect_count'], $data['skipped_count']], $case);
            $this->assertCount(4, $data['questions'], $case);
        }

        $this->assertSame(5 * 4, AttemptAnswer::count());
    }

    public function test_result_has_answers_explanations_and_topic_breakdown(): void
    {
        $osmosis = Topic::factory()->for($this->user)->create(['name' => 'Osmosis']);
        $this->quiz->questions()->where('position', 4)->update(['topic_id' => $osmosis->id]);
        $first = $this->quiz->questions()->first();

        $id = $this->submit($this->body([2, 1, null, 2]))->json('data.attempt.id');

        $this->assertApiEnvelope($this->withHeaders($this->bearerFor($this->user))->getJson("/api/v1/attempts/{$id}"), true)
            ->assertOk()
            ->assertJsonPath('data.attempt.quiz.id', $this->quiz->id)
            ->assertJsonPath('data.attempt.time_spent_seconds', 180)
            ->assertJsonPath('data.attempt.questions.0.explanation', $first->explanation)
            ->assertJsonPath('data.attempt.questions.0.correct_index', 2)
            ->assertJsonPath('data.attempt.questions.0.result', 'correct')
            ->assertJsonPath('data.attempt.questions.1.result', 'incorrect')
            ->assertJsonPath('data.attempt.questions.1.selected_index', 1)
            ->assertJsonPath('data.attempt.questions.2.result', 'skipped')
            ->assertJsonPath('data.attempt.questions.2.selected_index', null)
            ->assertJsonPath('data.attempt.topics.0', ['topic' => ['id' => $this->cells->id, 'name' => 'Cells'], 'correct' => 1, 'total' => 3, 'percentage' => 33.33])
            ->assertJsonPath('data.attempt.topics.1.percentage', 100);
    }

    public function test_no_quiz_endpoint_leaks_the_answers(): void
    {
        $this->quiz->questions()->get()->each(fn (Question $q) => $q->update(['explanation' => 'SECRET-EXPLANATION '.$q->id]));
        // Even after an attempt: a retake must not come with the answers.
        $this->submit($this->body([2, 0, null, 2]))->assertCreated();
        $headers = $this->bearerFor($this->user);

        foreach (["/api/v1/quizzes/{$this->quiz->id}", '/api/v1/quizzes', "/api/v1/quizzes/{$this->quiz->id}/attempts", '/api/v1/attempts'] as $url) {
            $response = $this->withHeaders($headers)->getJson($url)->assertOk();

            $this->assertStringNotContainsString('SECRET-EXPLANATION', $response->getContent(), $url);
            foreach ($this->keysOf($response->json()) as $key) {
                $this->assertDoesNotMatchRegularExpression('/correct|explanation|answer|solution|selected/i', $key, "{$url} exposes \"{$key}\"");
            }
        }

        // The check above does find these keys where they are allowed.
        $result = $this->withHeaders($headers)->getJson('/api/v1/attempts/'.QuizAttempt::value('id'))->json();
        $this->assertContains('correct_index', $this->keysOf($result));
        $this->assertContains('explanation', $this->keysOf($result));

        $this->assertSame(
            ['id', 'position', 'text', 'options', 'difficulty', 'topic'],
            array_keys($this->withHeaders($headers)->getJson("/api/v1/quizzes/{$this->quiz->id}")->json('data.quiz.questions.0')),
        );
    }

    /**
     * Every key at every depth.
     *
     * @return list<string>
     */
    private function keysOf(array $data): array
    {
        $keys = [];
        foreach ($data as $key => $value) {
            if (is_string($key)) {
                $keys[] = $key;
            }
            if (is_array($value)) {
                array_push($keys, ...$this->keysOf($value));
            }
        }

        return $keys;
    }

    public function test_same_client_uuid_returns_the_same_attempt(): void
    {
        $body = $this->body([2, 2, 2, 2]);

        $first = $this->submit($body)->assertCreated()->json('data.attempt');
        // Different answers with the same uuid change nothing.
        $again = $this->submit(['answers' => [], 'client_uuid' => strtoupper($body['client_uuid'])] + $body)
            ->assertOk()->assertJsonPath('message', 'This attempt was already submitted.')->json('data.attempt');

        $this->assertSame($first, $again);
        $this->assertSame(1, QuizAttempt::count());
        $this->assertSame(4, AttemptAnswer::count());
        $this->assertSame(4, TopicPerformance::sole()->attempted);
    }

    public function test_client_uuid_cannot_be_reused_for_another_quiz(): void
    {
        $body = $this->body([2]);
        $this->submit($body)->assertCreated();
        $other = Quiz::factory()->withQuestions(1)->for($this->user)->create();

        $this->assertApiEnvelope($this->submit($this->body([0], ['client_uuid' => $body['client_uuid']], $other), $other), false)->assertConflict();
        $this->assertSame(1, QuizAttempt::count());
    }

    public function test_two_students_can_use_the_same_uuid(): void
    {
        $body = $this->body([2]);
        $theirs = QuizAttempt::factory()->submitted()->create(['client_uuid' => $body['client_uuid']]);

        $this->assertNotSame($theirs->id, $this->submit($body)->assertCreated()->json('data.attempt.id'));
    }

    public function test_foreign_and_repeated_questions_are_rejected(): void
    {
        $foreign = Question::factory()->create();
        $own = $this->quiz->questions()->value('id');

        $this->assertApiEnvelope($this->submit($this->body([], ['answers' => [
            ['question_id' => $own, 'selected_index' => 1],
            ['question_id' => $foreign->id, 'selected_index' => 1],
        ]])), false)->assertUnprocessable()->assertJsonValidationErrors('answers.1.question_id');

        $this->submit($this->body([], ['answers' => [
            ['question_id' => $own, 'selected_index' => 1],
            ['question_id' => $own, 'selected_index' => 2],
        ]]))->assertUnprocessable();

        $this->assertSame(0, QuizAttempt::count());
    }

    public function test_body_is_validated(): void
    {
        $id = $this->quiz->questions()->value('id');

        foreach ([
            ['client_uuid', ['client_uuid' => 'abc']],
            ['answers', ['answers' => 'none']],
            ['answers.0', ['answers' => [5]]],
            ['answers.0.question_id', ['answers' => [['selected_index' => 1]]]],
            ['answers.0.selected_index', ['answers' => [['question_id' => $id, 'selected_index' => 4]]]],
            ['answers.0.selected_index', ['answers' => [['question_id' => $id, 'selected_index' => -1]]]],
            ['started_at', ['started_at' => 'whenever']],
            ['time_spent_seconds', ['time_spent_seconds' => -5]],
        ] as [$field, $override]) {
            $this->assertArrayHasKey($field, $this->submit($this->body([], $override))->assertUnprocessable()->json('errors'));
        }

        $this->submit([])->assertUnprocessable()->assertJsonValidationErrors(['client_uuid', 'answers', 'started_at', 'time_spent_seconds']);
        $this->assertSame(0, QuizAttempt::count());
    }

    public function test_score_from_the_client_is_ignored_and_clock_is_corrected(): void
    {
        $this->travelTo('2026-12-28 10:00:00');

        $this->submit($this->body([0], [
            'score' => 4, 'percentage' => 100, 'user_id' => User::factory()->create()->id, 'is_correct' => true,
            'started_at' => '2026-12-28T15:15:00+05:30', // 09:45 UTC
        ]))->assertCreated()->assertJsonPath('data.attempt.score', 0)->assertJsonPath('data.attempt.started_at', '2026-12-28T09:45:00+00:00');

        $this->submit($this->body([0], ['started_at' => '2027-01-05T00:00:00Z', 'time_spent_seconds' => 999999]))->assertCreated()
            ->assertJsonPath('data.attempt.started_at', '2026-12-28T10:00:00+00:00')
            ->assertJsonPath('data.attempt.time_spent_seconds', 86400);

        $this->assertSame(2, QuizAttempt::where('user_id', $this->user->id)->count());
    }

    public function test_quiz_that_is_not_ready_cannot_be_submitted(): void
    {
        $quiz = Quiz::factory()->generating()->for($this->user)->create();

        $this->submit($this->body([]), $quiz)->assertConflict()->assertJsonPath('message', 'This quiz is not ready yet.');
    }

    public function test_result_is_not_available_before_submission(): void
    {
        $open = QuizAttempt::factory()->for($this->user)->for($this->quiz)->create(['total' => 4]);
        $headers = $this->bearerFor($this->user);

        $response = $this->assertApiEnvelope($this->withHeaders($headers)->getJson("/api/v1/attempts/{$open->id}"), false)->assertConflict();
        $this->assertStringNotContainsString('correct_index', $response->getContent());

        $this->withHeaders($headers)->getJson('/api/v1/attempts')->assertJsonPath('data.meta.total', 0);
        $this->actingAs($this->user)->get("/attempts/{$open->id}")->assertRedirect("/quizzes/{$this->quiz->id}");
    }

    public function test_history_is_paginated_newest_first(): void
    {
        foreach ([3, 1, 2] as $days) {
            QuizAttempt::factory()->submitted()->for($this->user)->for($this->quiz)->create(['submitted_at' => now()->subDays($days), 'total' => $days]);
        }
        $other = QuizAttempt::factory()->submitted()->for($this->user)->create(['submitted_at' => now()]);
        QuizAttempt::factory()->submitted()->create();
        $headers = $this->bearerFor($this->user);

        $this->assertApiEnvelope($this->withHeaders($headers)->getJson('/api/v1/attempts?per_page=2'), true)
            ->assertJsonPath('data.meta.total', 4)->assertJsonPath('data.meta.last_page', 2)
            ->assertJsonPath('data.items.0.id', $other->id)
            ->assertJsonPath('data.items.1.total', 1);
        $this->withHeaders($headers)->getJson("/api/v1/quizzes/{$this->quiz->id}/attempts")
            ->assertJsonPath('data.meta.total', 3)->assertJsonPath('data.items.2.total', 3);
        $this->withHeaders($headers)->getJson('/api/v1/attempts?per_page=0')->assertUnprocessable();
    }

    public function test_topic_performance_over_two_attempts(): void
    {
        config(['studymate.quiz.recent_answers' => 6]);

        $this->submit($this->body([2, 2, 2, 0]))->assertCreated(); // 3 of 4
        $row = TopicPerformance::sole();
        $this->assertSame([4, 3, '75.00', '75.00', null], [$row->attempted, $row->correct, $row->overall_accuracy, $row->recent_accuracy, $row->level]);
        $this->assertSame($this->user->id, $row->user_id);

        $this->travel(5)->minutes();
        $this->submit($this->body([2, 0, null, 0]))->assertCreated(); // 1 of 4, skipped counts as wrong
        $row = TopicPerformance::sole();
        $this->assertSame([8, 4, '50.00'], [$row->attempted, $row->correct, $row->overall_accuracy]);
        // Last 6 answers: all 4 of the second attempt (1 right) + questions 4 and 3 of the first (1 right).
        $this->assertSame('33.33', $row->recent_accuracy);
        $this->assertTrue($row->last_attempted_at->isSameSecond(now()));
    }

    public function test_topic_performance_is_kept_per_topic_and_student(): void
    {
        $osmosis = Topic::factory()->for($this->user)->create();
        $this->quiz->questions()->where('position', '>', 2)->update(['topic_id' => $osmosis->id]);
        $this->quiz->questions()->where('position', 4)->update(['topic_id' => null]);
        $stranger = TopicPerformance::factory()->create(['attempted' => 9]);

        $this->submit($this->body([2, 2, 0, 2]))->assertCreated()->assertJsonPath('data.attempt.topics.2.topic', null);

        $rows = $this->user->topicPerformances()->get()->keyBy('topic_id');
        $this->assertCount(2, $rows);
        $this->assertSame([2, 2], [$rows[$this->cells->id]->attempted, $rows[$this->cells->id]->correct]);
        $this->assertSame([1, 0], [$rows[$osmosis->id]->attempted, $rows[$osmosis->id]->correct]);
        $this->assertSame(9, $stranger->fresh()->attempted);
    }

    public function test_submissions_are_rate_limited(): void
    {
        config(['studymate.quiz.submits_per_minute' => 1]);

        $this->submit($this->body([2]))->assertCreated();
        $this->assertApiEnvelope($this->submit($this->body([2])), false)->assertStatus(429);
    }
}
