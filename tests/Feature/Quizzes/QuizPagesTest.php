<?php

namespace Tests\Feature\Quizzes;

use App\Models\Material;
use App\Models\Quiz;
use App\Models\QuizAttempt;
use App\Models\Topic;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Tests\Concerns\FakesGemini;
use Tests\TestCase;

/**
 * Website: quiz tab, quiz list and history, taking a quiz, result, dashboard.
 */
class QuizPagesTest extends TestCase
{
    use FakesGemini;
    use RefreshDatabase;

    private User $user;

    private Material $material;

    private Topic $topic;

    protected function setUp(): void
    {
        parent::setUp();
        $this->configureAi();
        $this->user = User::factory()->create();
        $this->material = Material::factory()->ready()->for($this->user)->create(['title' => 'Cell biology', 'subject' => 'Biology']);
        $this->topic = Topic::factory()->for($this->user)->create(['subject' => 'Biology', 'name' => 'Osmosis']);
        $this->material->topics()->attach($this->topic->id);
    }

    private function tabUrl(): string
    {
        return "/materials/{$this->material->id}?tab=quiz";
    }

    public function test_quiz_tab_shows_the_setup_form(): void
    {
        $this->actingAs($this->user)->get($this->tabUrl())->assertOk()
            ->assertSee('New quiz')->assertSee('30 questions')->assertSee('Mixed')->assertSee('All topics')->assertSee('Osmosis')
            ->assertSee('Uses 1 AI request')
            ->assertSee('No quizzes yet');
    }

    public function test_generating_from_the_website_opens_the_quiz(): void
    {
        $this->fakeGemini($this->geminiOk($this->quizPayload(5, ['Osmosis'])));

        $response = $this->actingAs($this->user)->post("/materials/{$this->material->id}/quizzes", ['count' => 5, 'difficulty' => 'medium', 'topic_id' => '']);
        $quiz = Quiz::sole();
        $response->assertRedirect("/quizzes/{$quiz->id}")->assertSessionHas('toast.type', 'success');

        // The page for taking the quiz contains the questions but no answers.
        $page = $this->get("/quizzes/{$quiz->id}")->assertOk()
            ->assertSee('Start quiz')->assertSee('Question 1: which statement is true?')
            ->assertDontSee('SECRET-EXPLANATION')->assertDontSee('correct_index')->assertDontSee('"explanation"', false);
        $this->assertStringNotContainsString('correct_index', html_entity_decode(stripslashes($page->getContent())));

        $this->get($this->tabUrl())->assertSee('Not taken yet')->assertSee('href="'.route('quizzes.show', $quiz).'"', false);
    }

    public function test_failed_generation_shows_the_reason_and_try_again(): void
    {
        $this->fakeGemini($this->geminiOk('nope'), $this->geminiOk('nope'), $this->geminiOk($this->quizPayload(5, ['Osmosis'])));

        $this->actingAs($this->user)->post("/materials/{$this->material->id}/quizzes", ['count' => 5, 'difficulty' => 'medium'])
            ->assertRedirect($this->tabUrl())->assertSessionHas('toast.type', 'error');
        $quiz = Quiz::sole();

        $this->get($this->tabUrl())->assertSee('The AI returned an answer we could not use')->assertSee('Try again');
        $this->get("/quizzes/{$quiz->id}")->assertOk()->assertSee('This quiz could not be generated')->assertDontSee('Start quiz');

        $this->post("/quizzes/{$quiz->id}/retry")->assertRedirect("/quizzes/{$quiz->id}")->assertSessionHas('toast.type', 'success');
        $this->assertTrue($quiz->fresh()->isReady());
    }

    public function test_queued_generation_shows_a_loading_state(): void
    {
        Queue::fake();
        $this->actingAs($this->user)->post("/materials/{$this->material->id}/quizzes")->assertRedirect($this->tabUrl());
        $quiz = Quiz::sole();

        $this->get($this->tabUrl())->assertSee('Generating your quiz')->assertSee('aiStatusPoller', false)->assertDontSee('New quiz');
        $this->get("/quizzes/{$quiz->id}")->assertSee('Generating your quiz');
        $this->get('/quizzes')->assertOk()->assertSee('Queued');
        $this->getJson('/quizzes/statuses?ids[]='.$quiz->id)->assertExactJson(['statuses' => [$quiz->id => 'pending']]);
    }

    public function test_invalid_settings_are_explained(): void
    {
        $this->actingAs($this->user)->from($this->tabUrl())->followingRedirects()
            ->post("/materials/{$this->material->id}/quizzes", ['count' => 99])
            ->assertSee('Choose between 5 and 30 questions.');
    }

    public function test_submitting_and_the_result_page(): void
    {
        $quiz = Quiz::factory()->withQuestions(3, $this->topic, 1)->for($this->user)->for($this->material)->create(['title' => 'Cell biology']);
        $ids = $quiz->questions()->pluck('id');
        $quiz->questions()->first()->update(['text' => '<script>alert(1)</script> What?', 'explanation' => 'Because water moves.']);
        $body = [
            'client_uuid' => (string) Str::uuid(),
            'answers' => [
                ['question_id' => $ids[0], 'selected_index' => 1],
                ['question_id' => $ids[1], 'selected_index' => 0],
                ['question_id' => $ids[2], 'selected_index' => null],
            ],
            'started_at' => now()->subMinutes(2)->toIso8601String(),
            'time_spent_seconds' => 125,
        ];

        $url = $this->actingAs($this->user)->postJson("/quizzes/{$quiz->id}/attempts", $body)->assertCreated()->json('redirect');
        $this->assertSame($url, $this->postJson("/quizzes/{$quiz->id}/attempts", $body)->assertOk()->json('redirect'));
        $this->assertSame(1, QuizAttempt::count());

        $this->get($url)->assertOk()
            ->assertSee('1 / 3')->assertSee('33% correct')->assertSee('2 min 5 s')
            ->assertSee('Osmosis')->assertSee('1 of 3 · 33%')
            ->assertSee('Because water moves.')
            ->assertSee('Your answer, correct')->assertSee('Correct answer')->assertSee('Skipped')
            ->assertSee('Retake quiz')->assertSee('Back to material')->assertSee('Report an issue')
            ->assertSee('AI can make mistakes')
            ->assertDontSee('<script>alert(1)</script>', false);

        $this->get('/quizzes')->assertSee('1 / 3')->assertSee('Cell biology');
        $this->get('/quizzes?tab=history')->assertSee('2 min 5 s')->assertSee('33%');
        $this->get('/dashboard')->assertSee('Recent activity')->assertSee('33%')->assertSee('Correct answers in all quizzes');

        $this->post('/ai/reports', ['artifact_type' => 'question', 'artifact_id' => $ids[0], 'reason' => 'Wrong answer key.'])
            ->assertSessionHas('toast.type', 'success');
    }

    public function test_average_accuracy_weighs_every_question(): void
    {
        QuizAttempt::factory()->for($this->user)->create(['score' => 5, 'total' => 5, 'percentage' => 100, 'submitted_at' => now()]);
        QuizAttempt::factory()->for($this->user)->create(['score' => 6, 'total' => 15, 'percentage' => 40, 'submitted_at' => now()]);
        QuizAttempt::factory()->for($this->user)->create(); // not submitted
        QuizAttempt::factory()->submitted()->create();

        $this->actingAs($this->user)->get('/dashboard')->assertOk()
            ->assertViewHas('overview', fn (array $o) => $o['quizzes_completed'] === 2 && $o['average_accuracy'] === 55.0);
    }

    public function test_empty_states(): void
    {
        $this->actingAs($this->user)->get('/quizzes')->assertOk()->assertSee('No quizzes yet');
        $this->get('/quizzes?tab=history')->assertOk()->assertSee('No attempts yet');
        $this->get('/dashboard')->assertSee('No quizzes taken yet');
    }

    public function test_timer_is_off_by_default_and_configurable(): void
    {
        $quiz = Quiz::factory()->withQuestions(5)->for($this->user)->create();
        $this->actingAs($this->user)->get("/quizzes/{$quiz->id}")->assertDontSee('Time limit');

        config(['studymate.quiz.timer_seconds_per_question' => 90]);
        $this->get("/quizzes/{$quiz->id}")->assertSee('Time limit')->assertSee('7 min 30 s');
        $this->withHeaders($this->bearerFor($this->user))->getJson("/api/v1/quizzes/{$quiz->id}")->assertJsonPath('data.quiz.time_limit_seconds', 450);
    }

    public function test_quiz_without_its_material_still_works(): void
    {
        $quiz = Quiz::factory()->withQuestions(3)->for($this->user)->for($this->material)->create();
        $attempt = QuizAttempt::factory()->submitted()->for($this->user)->for($quiz)->create(['total' => 3]);
        $this->material->delete();

        $this->actingAs($this->user)->get("/quizzes/{$quiz->id}")->assertOk()->assertSee('Start quiz');
        $this->get('/quizzes')->assertOk()->assertSee('Material deleted');
        $this->get("/attempts/{$attempt->id}")->assertOk()->assertDontSee('Back to material');
    }

    public function test_deleting_a_quiz(): void
    {
        $quiz = Quiz::factory()->withQuestions(2)->for($this->user)->create();

        $this->actingAs($this->user)->delete("/quizzes/{$quiz->id}")->assertRedirect('/quizzes');
        $this->assertModelMissing($quiz);
    }
}
