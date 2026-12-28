<?php

namespace Tests\Feature\Materials;

use App\Enums\MaterialStatus;
use App\Jobs\ProcessMaterial;
use App\Models\Material;
use App\Models\User;
use App\Services\Materials\MaterialTextExtractor;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Tests\TestCase;

class ProcessMaterialJobTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('local');
    }

    public function test_upload_dispatches_a_real_queued_job(): void
    {
        Queue::fake();
        $user = User::factory()->create();

        $this->post('/api/v1/materials', ['file' => $this->fixtureUpload('sample.pdf'), 'subject' => 'Biology'], $this->bearerFor($user))
            ->assertCreated()
            ->assertJsonPath('data.material.status', 'uploaded')
            ->assertJsonPath('message', 'Material added. Text extraction is in progress.');

        Queue::assertPushed(ProcessMaterial::class, fn (ProcessMaterial $job) => $job->material->is(Material::first()));
    }

    public function test_job_moves_the_material_to_ready(): void
    {
        Storage::disk('local')->put('materials/1/a.pdf', file_get_contents(base_path('tests/Fixtures/sample.pdf')));
        $material = Material::factory()->create(['file_path' => 'materials/1/a.pdf']);

        ProcessMaterial::dispatchSync($material);

        $material->refresh();
        $this->assertSame(MaterialStatus::Ready, $material->status);
        $this->assertSame(2, $material->page_count);
        $this->assertNotNull($material->processed_at);
        $this->assertNull($material->error_message);
    }

    public function test_missing_file_fails_cleanly(): void
    {
        $material = Material::factory()->create(['file_path' => 'materials/1/gone.pdf']);

        ProcessMaterial::dispatchSync($material);

        $this->assertSame(MaterialStatus::Failed, $material->fresh()->status);
        $this->assertSame('The uploaded file could not be found. Please upload it again.', $material->fresh()->error_message);
    }

    public function test_unexpected_errors_never_escape_and_mark_the_material_failed(): void
    {
        $this->mock(MaterialTextExtractor::class)->shouldReceive('extract')->andThrow(new RuntimeException('boom'));
        $material = Material::factory()->create();

        ProcessMaterial::dispatchSync($material);

        $material->refresh();
        $this->assertSame(MaterialStatus::Failed, $material->status);
        $this->assertStringNotContainsString('boom', $material->error_message);
    }

    public function test_already_processed_materials_are_skipped(): void
    {
        $material = Material::factory()->ready()->create(['extracted_text' => 'Keep me']);

        ProcessMaterial::dispatchSync($material);

        $this->assertSame('Keep me', $material->fresh()->extracted_text);
    }
}
