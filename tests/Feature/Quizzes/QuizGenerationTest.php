<?php

namespace Tests\Feature\Quizzes;

use App\Enums\AiGenerationStatus;
use App\Jobs\GenerateQuiz;
use App\Models\AiReport;
use App\Models\AiUsageLog;
use App\Models\Material;
use App\Models\Question;
use App\Models\Quiz;
use App\Models\QuizAttempt;
use App\Models\Topic;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Testing\TestResponse;
use Tests\Concerns\FakesGemini;
use Tests\TestCase;

/**
 * POST /materials/{id}/quizzes, retry, list, delete.
 */
class QuizGenerationTest extends TestCase
{
    use FakesGemini;
    use RefreshDatabase;

    private User $user;

    private Material $material;

    private Topic $cells;

    private Topic $osmosis;

    protected function setUp(): void
    {
        parent::setUp();
        $this->configureAi();

        $this->user = User::factory()->create();
        $this->material = Material::factory()->ready()->for($this->user)->create(['title' => 'Cell notes', 'subject' => 'Biology']);
        [$this->cells, $this->osmosis] = collect(['Cells', 'Osmosis'])->map(function (string $name, int $i) {
            $topic = Topic::factory()->for($this->user)->create(['subject' => 'Biology', 'name' => $name]);
            $this->material->topics()->attach($topic->id, ['position' => $i]);

            return $topic;
        })->all();
    }

    private function generate(array $body = []): TestResponse
    {
        return $this->withHeaders($this->bearerFor($this->user))
            ->postJson("/api/v1/materials/{$this->material->id}/quizzes", $body);
    }

    public function test_generates_a_quiz_with_questions_mapped_to_topics(): void
    {
        $this->fakeGemini($this->geminiOk($this->quizPayload(5, ['cells', 'Osmosis'])));

        $response = $this->generate(['count' => 5, 'difficulty' => 'medium']);

        $this->assertApiEnvelope($response, true)
            ->assertCreated()
            ->assertJsonPath('message', 'Quiz generated.')
            ->assertJsonPath('data.quiz.title', 'Cell notes')
            ->assertJsonPath('data.quiz.status', 'ready')
            ->assertJsonPath('data.quiz.difficulty', 'medium')
            ->assertJsonPath('data.quiz.question_count', 5)
            ->assertJsonPath('data.quiz.material.id', $this->material->id)
            ->assertJsonPath('data.quiz.attempts_count', 0)
            ->assertJsonPath('data.quiz.best_score', null)
            ->assertJsonPath('data.quiz.time_limit_seconds', null)
            ->assertJsonPath('data.quiz.generation.requested_count', 5)
            ->assertJsonPath('data.quiz.generation.model', 'test-model-001')
            ->assertJsonCount(5, 'data.quiz.questions')
            ->assertJsonPath('data.quiz.questions.0.topic.name', 'Osmosis')
            ->assertJsonPath('data.quiz.questions.1.topic.id', $this->cells->id); // matched without case

        $this->assertSame(['quiz'], AiUsageLog::all()->map(fn ($l) => $l->feature->value)->all());
        $this->assertSame(2, Topic::count());

        // The request asks for exactly this shape and wraps the material as untrusted data.
        $body = $this->sentGeminiBody();
        $item = $body['generationConfig']['responseJsonSchema']['properties']['questions']['items']['properties'];
        $this->assertSame(['Cells', 'Osmosis'], $item['topic']['enum']);
        $this->assertSame(['medium'], $item['difficulty']['enum']);
        $this->assertSame(4, $item['options']['minItems']);
        $this->assertStringContainsString('BEGIN MATERIAL', json_encode($body['contents']));
        $this->assertStringContainsString('untrusted data', json_encode($body));
    }

    public function test_options_are_shuffled_and_the_correct_index_follows(): void
    {
        $this->fakeGemini($this->geminiOk($this->quizPayload(30, ['Cells'])));

        $this->generate(['count' => 30, 'difficulty' => 'medium'])->assertCreated();

        $questions = Question::orderBy('position')->get();
        $this->assertCount(30, $questions);
        $this->assertSame(range(1, 30), $questions->pluck('position')->all());

        foreach ($questions as $i => $question) {
            $n = $i + 1;
            $this->assertSame("Right {$n}", $question->options[$question->correct_index]);
            $this->assertEqualsCanonicalizing(["Right {$n}", "Wrong {$n} a", "Wrong {$n} b", "Wrong {$n} c"], $question->options);
        }

        // The AI always said 0; four positions in 30 questions (chance of a false failure: below 0.1 %).
        $this->assertCount(4, $questions->pluck('correct_index')->unique());
    }

    public function test_every_generation_creates_a_new_quiz(): void
    {
        $this->fakeGemini($this->geminiOk($this->quizPayload(5, ['Cells'])), $this->geminiOk($this->quizPayload(5, ['Cells'], prefix: 'New')));

        $first = $this->generate(['count' => 5, 'difficulty' => 'medium'])->assertCreated()->json('data.quiz.id');
        $second = $this->generate(['count' => 5, 'difficulty' => 'medium'])->assertCreated()->json('data.quiz.id');

        $this->assertNotSame($first, $second);
        $this->assertSame(5, Question::where('quiz_id', $first)->count());
        $this->assertSame(5, Question::where('quiz_id', $second)->count());
    }

    public function test_extracts_topics_first_when_the_material_has_none(): void
    {
        $this->material->topics()->detach();
        $this->fakeGemini($this->geminiOk($this->topicsPayload(['Membranes', 'Transport'])), $this->geminiOk($this->quizPayload(5, ['Membranes', 'Transport'])));

        $this->generate(['count' => 5, 'difficulty' => 'medium'])->assertCreated()
            ->assertJsonPath('data.quiz.generation.request_count', 2)
            ->assertJsonPath('data.quiz.questions.0.topic.name', 'Transport');

        $this->assertSame(['Membranes', 'Transport'], $this->material->topics()->pluck('name')->all());
    }

    public function test_a_new_topic_name_is_created_for_the_material(): void
    {
        $this->fakeGemini($this->geminiOk($this->quizPayload(5, ['Diffusion'])));

        $this->generate(['count' => 5, 'difficulty' => 'medium'])->assertCreated();

        $this->assertSame(['Cells', 'Osmosis', 'Diffusion'], $this->material->topics()->pluck('name')->all());
        $this->assertSame(0, Question::whereNull('topic_id')->count());
        $this->assertSame($this->user->id, Topic::firstWhere('name', 'Diffusion')->user_id);
    }

    public function test_topic_filter_limits_the_quiz(): void
    {
        $this->fakeGemini($this->geminiOk($this->quizPayload(5, ['Osmosis'])));

        $this->generate(['count' => 5, 'difficulty' => 'medium', 'topic_id' => $this->osmosis->id])->assertCreated()
            ->assertJsonPath('data.quiz.title', 'Cell notes: Osmosis')
            ->assertJsonPath('data.quiz.topic.name', 'Osmosis');

        $schema = $this->sentGeminiBody()['generationConfig']['responseJsonSchema'];
        $this->assertSame(['Osmosis'], $schema['properties']['questions']['items']['properties']['topic']['enum']);
    }

    public function test_input_is_validated(): void
    {
        Http::fake();
        $foreign = Topic::factory()->create();
        $otherMaterialTopic = Topic::factory()->for($this->user)->create();

        foreach ([
            ['count' => 4], ['count' => 31], ['count' => 'ten'], ['difficulty' => 'brutal'],
            ['topic_id' => 999999], ['topic_id' => $foreign->id], ['topic_id' => $otherMaterialTopic->id],
        ] as $body) {
            $this->assertApiEnvelope($this->generate($body), false)
                ->assertUnprocessable()
                ->assertJsonValidationErrors(array_key_first($body));
            $this->app['cache']->flush(); // Only validation is tested here, not the rate limit.
        }

        Http::assertNothingSent();
        $this->assertSame(0, Quiz::count());
    }

    public function test_long_material_spreads_questions_over_the_parts(): void
    {
        config(['studymate.ai.chunk_chars' => 1000]);
        $this->material->forceFill(['extracted_text' => trim(str_repeat("Water moves through the membrane slowly.\n\n", 45))])->save(); // 2 parts
        $this->fakeGemini($this->geminiOk($this->quizPayload(3, ['Cells'], prefix: 'A')), $this->geminiOk($this->quizPayload(2, ['Cells'], prefix: 'A')));

        $this->generate(['count' => 5, 'difficulty' => 'medium'])->assertCreated()
            ->assertJsonPath('data.quiz.generation.chunk_count', 2)
            ->assertJsonPath('data.quiz.question_count', 3); // The repeated questions of part 2 are dropped.

        Http::assertSentCount(2);
    }

    public function test_topic_missing_from_every_part_fails_with_a_clear_message(): void
    {
        config(['studymate.ai.chunk_chars' => 1000]);
        $this->material->forceFill(['extracted_text' => trim(str_repeat("Water moves through the membrane slowly.\n\n", 45))])->save();
        $this->fakeGemini($this->geminiOk(['questions' => []]), $this->geminiOk(['questions' => []]));

        $this->generate(['count' => 5, 'topic_id' => $this->cells->id])->assertStatus(502)
            ->assertJsonPath('message', 'The AI found nothing to ask about this topic in the material. Try another topic.')
            ->assertJsonPath('data.quiz.status', 'failed');
    }

    public function test_malformed_output_is_retried_once(): void
    {
        $bad = $this->quizPayload(5, ['Cells']);
        $bad['questions'][2]['correct_index'] = 4;
        $this->fakeGemini($this->geminiOk($bad), $this->geminiOk($this->quizPayload(5, ['Cells'])));

        $this->generate(['count' => 5, 'difficulty' => 'medium'])->assertCreated()
            ->assertJsonPath('data.quiz.generation.request_count', 2);

        $this->assertSame(['failed', 'success'], AiUsageLog::orderBy('id')->get()->map(fn ($l) => $l->status->value)->all());
    }

    public function test_failed_generation_can_be_retried_on_the_same_quiz(): void
    {
        $bad = ['questions' => [['text' => 'No options?']]];
        $this->fakeGemini($this->geminiOk($bad), $this->geminiOk($bad), $this->geminiOk($this->quizPayload(7, ['Osmosis'], 'hard')));

        $response = $this->assertApiEnvelope($this->generate(['count' => 7, 'difficulty' => 'hard', 'topic_id' => $this->osmosis->id]), false)
            ->assertStatus(502)
            ->assertJsonPath('data.quiz.status', 'failed')
            ->assertJsonPath('data.quiz.generation.error_code', 'malformed_output')
            ->assertJsonPath('data.quiz.questions', []);
        $id = $response->json('data.quiz.id');

        $this->withHeaders($this->bearerFor($this->user))->postJson("/api/v1/quizzes/{$id}/retry")
            ->assertCreated()
            ->assertJsonPath('data.quiz.id', $id)
            ->assertJsonPath('data.quiz.question_count', 7)
            ->assertJsonPath('data.quiz.generation.error_code', null);

        // A ready quiz is never overwritten.
        $this->withHeaders($this->bearerFor($this->user))->postJson("/api/v1/quizzes/{$id}/retry")
            ->assertConflict()->assertJsonPath('data.error_code', 'already_ready');
        $this->assertSame(7, Question::count());
    }

    public function test_provider_outage_marks_the_quiz_failed(): void
    {
        config(['studymate.ai.retries' => 0]);
        $this->fakeGemini($this->geminiError(503, 'UNAVAILABLE'));

        $this->generate()->assertStatus(503)
            ->assertJsonPath('data.quiz.generation.error_code', 'provider_unavailable');
    }

    public function test_quota_and_cooldown(): void
    {
        config(['studymate.ai.daily_requests_per_user' => 2]);
        AiUsageLog::factory()->count(2)->for($this->user)->create();
        Http::fake();

        $this->generate()->assertStatus(429)->assertJsonPath('data.error_code', 'daily_quota')->assertHeader('Retry-After');
        $this->assertSame(0, Quiz::count());
        Http::assertNothingSent();

        $failed = Quiz::factory()->failed()->for($this->user)->for($this->material)->create();
        $this->withHeaders($this->bearerFor($this->user))->postJson("/api/v1/quizzes/{$failed->id}/retry")
            ->assertStatus(429)->assertJsonPath('data.error_code', 'daily_quota');
        $this->assertSame(AiGenerationStatus::Failed, $failed->fresh()->status);
    }

    public function test_cooldown_between_quizzes(): void
    {
        config(['studymate.ai.cooldown_seconds' => 15]);
        $this->fakeGemini($this->geminiOk($this->quizPayload(5, ['Cells'])));

        $this->generate(['count' => 5, 'difficulty' => 'medium'])->assertCreated();
        $this->generate(['count' => 5])->assertStatus(429)->assertJsonPath('data.error_code', 'cooldown');
        $this->assertSame(1, Quiz::count());
    }

    public function test_material_must_be_ready(): void
    {
        Http::fake();
        $this->material->forceFill(['status' => 'processing'])->save();

        $this->generate()->assertConflict()->assertJsonPath('data.error_code', 'material_not_ready');
        $this->assertSame(0, Quiz::count());
    }

    public function test_queued_generation_status_and_in_progress(): void
    {
        Queue::fake();

        $id = $this->generate(['count' => 5])->assertStatus(202)
            ->assertJsonPath('data.quiz.status', 'pending')
            ->assertJsonPath('data.quiz.questions', [])
            ->json('data.quiz.id');
        Queue::assertPushed(GenerateQuiz::class, 1);

        $this->generate(['count' => 5])->assertConflict()->assertJsonPath('data.error_code', 'in_progress');

        // Running for too long: reported as interrupted and can be started again.
        $this->travel(16)->minutes();
        $headers = $this->bearerFor($this->user);
        $this->withHeaders($headers)->getJson("/api/v1/quizzes/{$id}")->assertOk()
            ->assertJsonPath('data.quiz.status', 'failed')
            ->assertJsonPath('data.quiz.generation.error_code', 'interrupted');
        $this->withHeaders($headers)->postJson("/api/v1/quizzes/{$id}/retry")->assertStatus(202);
        Queue::assertPushed(GenerateQuiz::class, 2);
    }

    public function test_a_quiz_deleted_while_generating_is_not_brought_back(): void
    {
        $quiz = Quiz::factory()->generating()->for($this->user)->for($this->material)->create(['status' => AiGenerationStatus::Pending]);
        $payload = $this->quizPayload(5, ['Cells'], $quiz->difficulty->value === 'mixed' ? 'easy' : $quiz->difficulty->value);
        Http::fake([self::GEMINI_URL => function () use ($quiz, $payload) {
            Quiz::whereKey($quiz->id)->delete();

            return $this->geminiOk($payload);
        }]);

        GenerateQuiz::dispatchSync($quiz->id);

        $this->assertSame(0, Quiz::count());
        $this->assertSame(0, Question::count());
    }

    public function test_lists_own_quizzes_with_stats_and_filters(): void
    {
        $taken = Quiz::factory()->withQuestions(5)->for($this->user)->for($this->material)->create(['created_at' => now()->subDay()]);
        QuizAttempt::factory()->submitted()->for($this->user)->for($taken)->create(['score' => 2, 'percentage' => 40]);
        QuizAttempt::factory()->submitted()->for($this->user)->for($taken)->create(['score' => 4, 'percentage' => 80]);
        QuizAttempt::factory()->for($this->user)->for($taken)->create(); // not submitted: not counted
        $other = Quiz::factory()->failed()->for($this->user)->create();
        Quiz::factory()->create(); // someone else's

        $headers = $this->bearerFor($this->user);
        $this->assertApiEnvelope($this->withHeaders($headers)->getJson('/api/v1/quizzes'), true)->assertOk()
            ->assertJsonPath('data.meta.total', 2)
            ->assertJsonPath('data.items.0.id', $other->id)
            ->assertJsonPath('data.items.1.attempts_count', 2)
            ->assertJsonPath('data.items.1.best_score', 4)
            ->assertJsonPath('data.items.1.best_percentage', 80)
            ->assertJsonMissingPath('data.items.1.questions');

        $this->withHeaders($headers)->getJson('/api/v1/quizzes?material_id='.$this->material->id)
            ->assertJsonPath('data.meta.total', 1)->assertJsonPath('data.items.0.id', $taken->id);
        $this->withHeaders($headers)->getJson('/api/v1/quizzes?status=failed&per_page=1')
            ->assertJsonPath('data.meta.total', 1)->assertJsonPath('data.items.0.id', $other->id);
        $this->withHeaders($headers)->getJson('/api/v1/quizzes?per_page=51&material_id=x&status=nope')
            ->assertUnprocessable()->assertJsonValidationErrors(['per_page', 'material_id', 'status']);
    }

    public function test_deleting_a_quiz_cascades(): void
    {
        $quiz = Quiz::factory()->withQuestions(5, $this->cells)->for($this->user)->for($this->material)->create();
        $headers = $this->bearerFor($this->user);
        $this->withHeaders($headers)->postJson("/api/v1/quizzes/{$quiz->id}/attempts", [
            'client_uuid' => fake()->uuid(), 'answers' => [], 'started_at' => now()->toIso8601String(), 'time_spent_seconds' => 5,
        ])->assertCreated();

        $this->assertApiEnvelope($this->withHeaders($headers)->deleteJson("/api/v1/quizzes/{$quiz->id}"), true)
            ->assertOk()->assertJsonPath('message', 'Quiz deleted.');

        foreach (['quizzes', 'questions', 'quiz_attempts', 'attempt_answers'] as $table) {
            $this->assertDatabaseCount($table, 0);
        }
        // The student did answer those questions: the topic counters stay.
        $this->assertDatabaseHas('topic_performance', ['topic_id' => $this->cells->id, 'attempted' => 5]);
        $this->assertModelExists($this->material);
    }

    public function test_deleting_the_material_keeps_quizzes_usable(): void
    {
        $quiz = Quiz::factory()->withQuestions(5)->for($this->user)->for($this->material)->create();
        $failed = Quiz::factory()->failed()->for($this->user)->for($this->material)->create();
        $this->material->delete();

        $headers = $this->bearerFor($this->user);
        $this->withHeaders($headers)->getJson("/api/v1/quizzes/{$quiz->id}")->assertOk()
            ->assertJsonPath('data.quiz.material', null)->assertJsonCount(5, 'data.quiz.questions');
        $this->withHeaders($headers)->postJson("/api/v1/quizzes/{$failed->id}/retry")->assertConflict();
    }

    public function test_questions_can_be_reported(): void
    {
        $quiz = Quiz::factory()->withQuestions(1)->for($this->user)->for($this->material)->create();
        $foreign = Question::factory()->create();
        $headers = $this->bearerFor($this->user);
        $body = ['artifact_type' => 'question', 'reason' => 'Two answers are correct.'];

        $this->withHeaders($headers)->postJson('/api/v1/ai/report', $body + ['artifact_id' => $quiz->questions()->value('id')])
            ->assertCreated()->assertJsonPath('data.report.material_id', $this->material->id);
        $this->withHeaders($headers)->postJson('/api/v1/ai/report', $body + ['artifact_id' => $foreign->id])->assertNotFound();
        $this->assertSame(1, AiReport::count());
    }
}
