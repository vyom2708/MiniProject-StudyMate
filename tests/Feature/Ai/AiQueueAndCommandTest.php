<?php

namespace Tests\Feature\Ai;

use App\Enums\AiGenerationStatus;
use App\Jobs\GenerateFlashcards;
use App\Jobs\GenerateSummary;
use App\Models\AiGeneration;
use App\Models\AiReport;
use App\Models\AiUsageLog;
use App\Models\Material;
use App\Models\Summary;
use App\Models\User;
use App\Services\Ai\AiArtifactStore;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Tests\Concerns\FakesGemini;
use Tests\TestCase;

class AiQueueAndCommandTest extends TestCase
{
    use FakesGemini;
    use RefreshDatabase;

    public function test_with_a_real_queue_the_api_answers_202_and_the_job_finishes_later(): void
    {
        $this->configureAi();
        Queue::fake();
        $user = User::factory()->create();
        $material = Material::factory()->ready()->for($user)->create();

        $this->withHeaders($this->bearerFor($user))->postJson('/api/v1/materials/'.$material->id.'/flashcards', ['count' => 5])
            ->assertStatus(202)
            ->assertJsonPath('message', 'Flashcards generation started.')
            ->assertJsonPath('data.generation.status', 'pending')
            ->assertJsonPath('data.flashcards', []);

        Queue::assertPushed(GenerateFlashcards::class, 1);

        // A second request while it is queued is refused.
        $this->withHeaders($this->bearerFor($user))->postJson('/api/v1/materials/'.$material->id.'/flashcards')
            ->assertStatus(409);
    }

    public function test_job_marks_generation_failed_when_the_worker_gives_up(): void
    {
        $generation = AiGeneration::factory()->create(['status' => AiGenerationStatus::Generating]);

        (new GenerateSummary($generation->id))->failed(new \RuntimeException('Timed out'));

        $this->assertSame(AiGenerationStatus::Failed, $generation->fresh()->status);
        $this->assertSame('timeout', $generation->fresh()->error_code);
    }

    public function test_job_ignores_generations_that_are_not_pending(): void
    {
        Http::fake();
        $generation = AiGeneration::factory()->create(['status' => AiGenerationStatus::Ready]);

        (new GenerateSummary($generation->id))->handle(app(AiArtifactStore::class));

        Http::assertNothingSent();
        $this->assertSame(AiGenerationStatus::Ready, $generation->fresh()->status);
    }

    public function test_deleting_a_material_removes_ai_content_but_keeps_reports_and_logs(): void
    {
        $summary = Summary::factory()->create();
        $material = $summary->material;
        AiGeneration::factory()->for($material->user)->for($material)->create();
        $report = AiReport::factory()->create(['user_id' => $material->user_id, 'material_id' => $material->id, 'artifact_id' => $summary->id]);
        $log = AiUsageLog::factory()->for($material->user)->create(['material_id' => $material->id]);

        $material->delete();

        $this->assertFalse(AiGeneration::where('material_id', $material->id)->exists());
        $this->assertModelMissing($summary);
        $this->assertNull($report->fresh()->material_id);
        $this->assertNull($log->fresh()->material_id);
    }

    public function test_ai_check_command_success(): void
    {
        $this->configureAi();
        $this->fakeGemini($this->geminiOk(['ok' => true, 'reply' => 'pong']));

        $this->artisan('studymate:ai-check')
            ->expectsOutputToContain('set (15 characters, not shown)')
            ->expectsOutputToContain('It works. gemini answered "pong"')
            ->doesntExpectOutputToContain('test-secret-key')
            ->assertSuccessful();

        $log = AiUsageLog::sole();
        $this->assertSame('health_check', $log->feature->value);
        $this->assertNull($log->user_id);
    }

    public function test_ai_check_command_explains_failures(): void
    {
        $this->configureAi();
        $this->fakeGemini($this->geminiError(404, 'NOT_FOUND', 'models/test-model is not found'));

        $this->artisan('studymate:ai-check')
            ->expectsOutputToContain('model_not_found')
            ->expectsOutputToContain('Pick a current model id')
            ->assertFailed();

        config(['services.gemini.api_key' => '']);
        $this->artisan('studymate:ai-check')
            ->expectsOutputToContain('AI is not configured.')
            ->assertFailed();
    }
}
