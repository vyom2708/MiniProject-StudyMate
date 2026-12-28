<?php

namespace Tests\Feature\Web;

use App\Enums\AiArtifactType;
use App\Enums\AiGenerationStatus;
use App\Enums\MaterialStatus;
use App\Models\AiGeneration;
use App\Models\AiReport;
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
 * Website side of the AI Study Lab: material tabs, generate / regenerate,
 * reports, the status poller and the Study Lab page.
 */
class StudyLabPagesTest extends TestCase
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
        $this->material = Material::factory()->ready()->for($this->user)->create(['title' => 'Cell biology', 'subject' => 'Biology']);
    }

    private function tab(string $tab): TestResponse
    {
        return $this->actingAs($this->user)->get('/materials/'.$this->material->id.'?tab='.$tab);
    }

    public function test_material_page_has_tabs_and_empty_states(): void
    {
        $this->tab('overview')->assertOk()
            ->assertSee('Overview')->assertSee('Summary')->assertSee('Key points and terms')->assertSee('Flashcards')
            ->assertSee('Text preview');

        $this->tab('summary')->assertOk()
            ->assertSee('No summary yet')
            ->assertSee('Generate summary')
            ->assertSee('Uses 1 AI request')
            ->assertSee('40 of 40 left today');

        $this->tab('key-points')->assertOk()->assertSee('No key points yet');

        $this->tab('flashcards')->assertOk()
            ->assertSee('No flashcards yet')
            ->assertSee('Number of cards')
            ->assertSee('Uses 2 AI requests'); // topics + cards

        $this->tab('unknown')->assertOk()->assertSee('Text preview');
    }

    public function test_generating_a_summary_on_the_website(): void
    {
        $this->fakeGemini($this->geminiOk($this->summaryPayload()));

        $this->actingAs($this->user)->post('/materials/'.$this->material->id.'/summary')
            ->assertRedirect('/materials/'.$this->material->id.'?tab=summary')
            ->assertSessionHas('toast', ['type' => 'success', 'message' => 'Summary ready.']);

        $this->tab('summary')->assertOk()
            ->assertSee('Plants turn light into chemical energy.')
            ->assertSee('Photosynthesis basics')
            ->assertSee('AI can make mistakes. Check important facts against your material.')
            ->assertSee('Report an issue')
            ->assertSee('Regenerate the summary?');

        $this->tab('key-points')->assertOk()
            ->assertSee('It produces glucose and oxygen.')
            ->assertSee('Chlorophyll')
            ->assertSee('The green pigment that absorbs light.');

        $this->tab('overview')->assertSee('Found by AI');
    }

    public function test_failed_generation_shows_retry(): void
    {
        $this->fakeGemini($this->geminiOk('nope'), $this->geminiOk('nope'));

        $this->actingAs($this->user)->post('/materials/'.$this->material->id.'/summary')
            ->assertSessionHas('toast', ['type' => 'error', 'message' => 'The AI returned an answer we could not use. Please try again.']);

        $this->tab('summary')->assertSee('Generation failed')->assertSee('Try again');
    }

    public function test_in_progress_generation_shows_progress_and_polls(): void
    {
        Http::fake();
        AiGeneration::factory()->for($this->user)->for($this->material)->create(['status' => AiGenerationStatus::Generating]);

        $this->tab('summary')->assertSee('Generating the summary...')->assertSee('aiStatusPoller', false);

        $this->actingAs($this->user)->getJson('/materials/'.$this->material->id.'/ai-status')
            ->assertOk()
            ->assertExactJson(['statuses' => ['summary' => 'generating', 'flashcards' => 'none', 'topics' => 'none']]);
    }

    public function test_rejected_requests_come_back_as_error_toasts(): void
    {
        Http::fake();
        config(['studymate.ai.daily_requests_per_user' => 0]);

        $this->actingAs($this->user)->post('/materials/'.$this->material->id.'/flashcards', ['count' => 10])
            ->assertRedirect('/materials/'.$this->material->id.'?tab=flashcards')
            ->assertSessionHas('toast', ['type' => 'error', 'message' => 'You have used all your AI requests for today. They reset at midnight.']);

        $this->actingAs($this->user)->post('/materials/'.$this->material->id.'/flashcards', ['count' => 50])
            ->assertSessionHasErrors('count');

        Http::assertNothingSent();
    }

    public function test_flashcard_study_mode(): void
    {
        $topic = Topic::factory()->for($this->user)->create(['subject' => 'Biology', 'name' => 'Cell membranes']);
        $this->material->topics()->attach($topic->id);
        Flashcard::factory()->count(3)->for($this->user)->create(['material_id' => $this->material->id, 'topic_id' => $topic->id, 'front' => 'What is <b>osmosis</b>?']);
        AiGeneration::factory()->for($this->user)->for($this->material)->create(['type' => AiArtifactType::Flashcards, 'options' => ['count' => 5]]);

        $this->tab('flashcards')->assertOk()
            ->assertSee('Study mode')
            ->assertSee('flashcardDeck', false)
            ->assertSee('Show all 3 cards')
            ->assertSee('Fewer cards than requested')
            ->assertSee('Regenerate flashcards?')
            ->assertSee('What is &lt;b&gt;osmosis&lt;/b&gt;?', false) // escaped
            ->assertDontSee('What is <b>osmosis</b>?', false);
    }

    public function test_not_ready_material_explains_why(): void
    {
        $this->material->forceFill(['status' => MaterialStatus::Failed, 'error_message' => 'Scanned PDF'])->save();

        $this->tab('summary')->assertSee('Not available for this material yet')->assertDontSee('Generate summary');
    }

    public function test_partial_input_notice(): void
    {
        Summary::factory()->for($this->user)->create(['material_id' => $this->material->id]);
        AiGeneration::factory()->for($this->user)->for($this->material)->create([
            'is_partial' => true, 'input_chars' => 100000, 'source_chars' => 180000,
        ]);

        $this->tab('summary')->assertSee('Only part of this material was used')->assertSee('100,000 of')->assertSee('180,000');
    }

    public function test_report_from_the_website(): void
    {
        $summary = Summary::factory()->for($this->user)->create(['material_id' => $this->material->id]);

        $this->actingAs($this->user)->from('/materials/'.$this->material->id.'?tab=summary')->post('/ai/reports', [
            'artifact_type' => 'summary',
            'artifact_id' => $summary->id,
            'reason' => 'The second point is wrong.',
        ])->assertRedirect('/materials/'.$this->material->id.'?tab=summary')
            ->assertSessionHas('toast', ['type' => 'success', 'message' => 'Thanks for the report. We will review it.']);

        $this->assertSame(1, AiReport::count());

        $foreign = Summary::factory()->create();
        $this->actingAs($this->user)->post('/ai/reports', [
            'artifact_type' => 'summary', 'artifact_id' => $foreign->id, 'reason' => 'Not mine at all.',
        ])->assertNotFound();
    }

    public function test_web_ai_routes_are_owner_only(): void
    {
        Http::fake();
        $intruder = User::factory()->create();
        $id = $this->material->id;

        $this->actingAs($intruder)->post("/materials/{$id}/summary")->assertNotFound();
        $this->actingAs($intruder)->post("/materials/{$id}/flashcards")->assertNotFound();
        $this->actingAs($intruder)->get("/materials/{$id}/ai-status")->assertNotFound();
        $this->actingAs($intruder)->get("/materials/{$id}?tab=summary")->assertNotFound();

        $this->app['auth']->forgetGuards();
        $this->post("/materials/{$id}/summary")->assertRedirect('/login');
        Http::assertNothingSent();
    }

    public function test_study_lab_lists_generated_content(): void
    {
        $other = Material::factory()->ready()->for($this->user)->create(['title' => 'Organic chemistry']);
        Summary::factory()->for($this->user)->create(['material_id' => $this->material->id]);
        AiGeneration::factory()->for($this->user)->for($this->material)->create();
        Flashcard::factory()->count(4)->for($this->user)->create(['material_id' => $other->id]);
        AiGeneration::factory()->for($this->user)->for($other)->create(['type' => AiArtifactType::Flashcards]);

        // Someone else's content never shows.
        $stranger = Material::factory()->ready()->create(['title' => 'Secret diary']);
        AiGeneration::factory()->for($stranger->user)->for($stranger)->create();

        $this->actingAs($this->user)->get('/study-lab')->assertOk()
            ->assertSee('Study Lab')
            ->assertSee('Cell biology')
            ->assertSee('Organic chemistry')
            ->assertSee('4 cards')
            ->assertSee('AI requests left')
            ->assertDontSee('Secret diary')
            ->assertSee('href="'.route('materials.show', [$this->material, 'tab' => 'summary']).'"', false);
    }

    public function test_study_lab_empty_state_and_sidebar_link(): void
    {
        $this->actingAs($this->user)->get('/study-lab')->assertOk()
            ->assertSee('Nothing generated yet')
            ->assertSee('href="'.route('study-lab').'"', false);
    }
}
