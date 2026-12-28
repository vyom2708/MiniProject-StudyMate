<?php

namespace Tests\Feature\Ai;

use App\Models\AiReport;
use App\Models\AiUsageLog;
use App\Models\Flashcard;
use App\Models\Material;
use App\Models\Summary;
use App\Models\Topic;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Testing\TestResponse;
use Tests\Concerns\FakesGemini;
use Tests\TestCase;

/**
 * Flashcards, topics, AI reports and the usage endpoint.
 */
class FlashcardsApiTest extends TestCase
{
    use FakesGemini;
    use RefreshDatabase;

    private User $user;

    private Material $material;

    protected function setUp(): void
    {
        parent::setUp();
        $this->configureAi();

        $this->user = User::factory()->create();
        $this->material = Material::factory()->ready()->for($this->user)->create(['subject' => 'Biology']);
    }

    private function generate(array $body = []): TestResponse
    {
        return $this->withHeaders($this->bearerFor($this->user))
            ->postJson('/api/v1/materials/'.$this->material->id.'/flashcards', $body);
    }

    public function test_extracts_topics_first_then_generates_tagged_flashcards(): void
    {
        $topics = ['Photosynthesis basics', 'Chloroplast structure', 'Light reactions'];
        $this->fakeGemini($this->geminiOk($this->topicsPayload($topics)), $this->geminiOk($this->flashcardsPayload(5, $topics)));

        $response = $this->generate(['count' => 5]);

        $this->assertApiEnvelope($response, true)
            ->assertCreated()
            ->assertJsonPath('message', 'Flashcards generated.')
            ->assertJsonCount(5, 'data.flashcards')
            ->assertJsonPath('data.flashcards.0.front', 'Question 1: what does step 1 produce?')
            ->assertJsonPath('data.flashcards.0.back', 'Answer 1.')
            ->assertJsonPath('data.flashcards.0.topic.name', 'Chloroplast structure')
            ->assertJsonPath('data.generation.requested_count', 5)
            ->assertJsonPath('data.generation.request_count', 2);

        $this->assertSame(5, Flashcard::where('material_id', $this->material->id)->whereNotNull('topic_id')->count());
        $this->assertSame(['topic_extraction', 'flashcards'], AiUsageLog::orderBy('id')->get()->map(fn ($l) => $l->feature->value)->all());

        // The flashcard request restricts "topic" to the material's topics.
        $schema = $this->sentGeminiBody(1)['generationConfig']['responseJsonSchema'];
        $this->assertSame($topics, $schema['properties']['flashcards']['items']['properties']['topic']['enum']);
        $this->assertSame(5, $schema['properties']['flashcards']['maxItems']);

        $this->withHeaders($this->bearerFor($this->user))->getJson('/api/v1/materials/'.$this->material->id.'/topics')
            ->assertOk()
            ->assertJsonPath('data.topics.0.name', 'Photosynthesis basics')
            ->assertJsonPath('data.topics.0.subject', 'Biology')
            ->assertJsonPath('data.generation.status', 'ready');
    }

    public function test_uses_existing_topics_without_another_extraction(): void
    {
        $topic = Topic::factory()->for($this->user)->create(['subject' => 'Biology', 'name' => 'Cell membranes']);
        $this->material->topics()->attach($topic->id, ['position' => 0]);
        $this->fakeGemini($this->geminiOk($this->flashcardsPayload(10, ['Cell membranes'])));

        $this->generate()->assertCreated()->assertJsonCount(10, 'data.flashcards'); // default count

        Http::assertSentCount(1);
    }

    public function test_extra_cards_are_trimmed_and_unknown_topics_left_untagged(): void
    {
        $this->material->topics()->attach(Topic::factory()->for($this->user)->create(['subject' => 'Biology', 'name' => 'Cells'])->id);
        $payload = $this->flashcardsPayload(7, ['Not a real topic']);
        $this->fakeGemini($this->geminiOk($payload));

        $this->generate(['count' => 5])->assertCreated()->assertJsonCount(5, 'data.flashcards')
            ->assertJsonPath('data.flashcards.0.topic', null);
    }

    public function test_fewer_cards_than_requested_are_accepted(): void
    {
        $this->material->topics()->attach(Topic::factory()->for($this->user)->create(['subject' => 'Biology', 'name' => 'Cells'])->id);
        $this->fakeGemini($this->geminiOk($this->flashcardsPayload(3, ['Cells'])));

        $this->generate(['count' => 10])->assertCreated()
            ->assertJsonCount(3, 'data.flashcards')
            ->assertJsonPath('data.generation.requested_count', 10);
    }

    public function test_count_is_validated(): void
    {
        Http::fake();

        foreach ([4, 31, 'ten'] as $count) {
            $this->assertApiEnvelope($this->generate(['count' => $count]), false)
                ->assertUnprocessable()
                ->assertJsonValidationErrors('count');
        }

        Http::assertNothingSent();
    }

    public function test_saved_set_is_reused_and_regenerate_replaces_it(): void
    {
        $this->material->topics()->attach(Topic::factory()->for($this->user)->create(['subject' => 'Biology', 'name' => 'Cells'])->id);
        $this->fakeGemini(
            $this->geminiOk($this->flashcardsPayload(5, ['Cells'], 'Old')),
            $this->geminiOk($this->flashcardsPayload(6, ['Cells'], 'New')),
        );

        $this->generate(['count' => 5])->assertCreated();
        $oldIds = Flashcard::pluck('id')->all();

        $this->generate(['count' => 20])->assertOk()->assertJsonCount(5, 'data.flashcards');
        Http::assertSentCount(1);

        $this->generate(['count' => 6, 'regenerate' => true])->assertCreated()
            ->assertJsonCount(6, 'data.flashcards')
            ->assertJsonPath('data.flashcards.0.front', 'New 1: what does step 1 produce?');

        $this->assertSame(6, Flashcard::count());
        $this->assertEmpty(array_intersect($oldIds, Flashcard::pluck('id')->all()));

        $this->withHeaders($this->bearerFor($this->user))->getJson('/api/v1/materials/'.$this->material->id.'/flashcards')
            ->assertOk()
            ->assertJsonCount(6, 'data.flashcards')
            ->assertJsonPath('data.generation.requested_count', 6);
    }

    public function test_malformed_flashcards_are_retried_once(): void
    {
        $this->material->topics()->attach(Topic::factory()->for($this->user)->create(['subject' => 'Biology', 'name' => 'Cells'])->id);
        $this->fakeGemini(
            $this->geminiOk(['flashcards' => [['front' => '', 'back' => 'x', 'topic' => 'Cells']]]),
            $this->geminiOk($this->flashcardsPayload(5, ['Cells'])),
        );

        $this->generate(['count' => 5])->assertCreated();
        Http::assertSentCount(2);
    }

    public function test_reports_own_artifacts(): void
    {
        $summary = Summary::factory()->for($this->user)->create(['material_id' => $this->material->id]);
        $card = Flashcard::factory()->for($this->user)->create(['material_id' => $this->material->id]);
        $topic = Topic::factory()->for($this->user)->create(['material_id' => $this->material->id]);
        $headers = $this->bearerFor($this->user);

        foreach ([['summary', $summary->id], ['flashcard', $card->id], ['topic', $topic->id]] as [$type, $id]) {
            $this->assertApiEnvelope($this->withHeaders($headers)->postJson('/api/v1/ai/report', [
                'artifact_type' => $type,
                'artifact_id' => $id,
                'reason' => '  This fact is not in my notes.  ',
            ]), true)
                ->assertCreated()
                ->assertJsonPath('data.report.artifact_type', $type)
                ->assertJsonPath('data.report.material_id', $this->material->id)
                ->assertJsonPath('data.report.reason', 'This fact is not in my notes.')
                ->assertJsonPath('data.report.status', 'open');
        }

        $this->assertSame(3, AiReport::where('user_id', $this->user->id)->count());
    }

    public function test_cannot_report_another_users_artifact(): void
    {
        $foreign = Summary::factory()->create();

        $this->assertApiEnvelope($this->withHeaders($this->bearerFor($this->user))->postJson('/api/v1/ai/report', [
            'artifact_type' => 'summary',
            'artifact_id' => $foreign->id,
            'reason' => 'Trying to report someone else.',
        ]), false)->assertNotFound()->assertJsonPath('message', 'Resource not found.');

        $this->assertSame(0, AiReport::count());
    }

    public function test_report_is_validated(): void
    {
        $this->withHeaders($this->bearerFor($this->user))->postJson('/api/v1/ai/report', [
            'artifact_type' => 'quiz',
            'artifact_id' => 0,
            'reason' => 'bad',
        ])->assertUnprocessable()->assertJsonValidationErrors(['artifact_type', 'artifact_id', 'reason']);
    }

    public function test_usage_shows_the_students_own_remaining_quota(): void
    {
        config(['studymate.ai.daily_requests_per_user' => 10]);
        AiUsageLog::factory()->count(3)->for($this->user)->create();
        AiUsageLog::factory()->failed()->for($this->user)->create(['error_code' => 'malformed_output']);
        AiUsageLog::factory()->failed()->for($this->user)->create(['error_code' => 'provider_unavailable']);
        AiUsageLog::factory()->count(5)->create(); // someone else

        $this->assertApiEnvelope($this->withHeaders($this->bearerFor($this->user))->getJson('/api/v1/ai/usage'), true)
            ->assertOk()
            ->assertJsonPath('data.usage.daily_limit', 10)
            ->assertJsonPath('data.usage.used_today', 4)
            ->assertJsonPath('data.usage.remaining_today', 6)
            ->assertJsonPath('data.usage.available_in_seconds', 0)
            ->assertJsonStructure(['data' => ['usage' => ['resets_at', 'cooldown_seconds']]]);
    }

    public function test_global_daily_cap(): void
    {
        Http::fake();
        config(['studymate.ai.daily_requests_global' => 5]);
        AiUsageLog::factory()->count(5)->create();

        $this->generate()->assertStatus(429)->assertJsonPath('data.error_code', 'global_quota');
        Http::assertNothingSent();
    }
}
