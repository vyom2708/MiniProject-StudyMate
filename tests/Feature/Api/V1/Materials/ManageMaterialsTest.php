<?php

namespace Tests\Feature\Api\V1\Materials;

use App\Models\Material;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ManageMaterialsTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    /** @var array<string, string> */
    private array $auth;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('local');
        $this->user = User::factory()->create();
        $this->auth = $this->bearerFor($this->user);
    }

    public function test_list_is_paginated_and_newest_first(): void
    {
        foreach (range(1, 3) as $i) {
            Material::factory()->for($this->user)->create(['title' => "Material $i", 'created_at' => now()->subDays(10 - $i)]);
        }
        Material::factory()->create(); // someone else's

        $response = $this->getJson('/api/v1/materials?per_page=2', $this->auth);

        $this->assertApiEnvelope($response, true)
            ->assertOk()
            ->assertJsonCount(2, 'data.items')
            ->assertJsonPath('data.items.0.title', 'Material 3')
            ->assertJsonPath('data.items.1.title', 'Material 2')
            ->assertJsonPath('data.meta', ['current_page' => 1, 'per_page' => 2, 'total' => 3, 'last_page' => 2])
            ->assertJsonMissingPath('data.items.0.preview')
            ->assertJsonMissingPath('data.items.0.file_path');

        $this->getJson('/api/v1/materials?per_page=2&page=2', $this->auth)
            ->assertJsonCount(1, 'data.items')
            ->assertJsonPath('data.items.0.title', 'Material 1');
    }

    public function test_empty_list_keeps_the_shape(): void
    {
        $this->getJson('/api/v1/materials', $this->auth)
            ->assertOk()
            ->assertJsonPath('data.items', [])
            ->assertJsonPath('data.meta.total', 0)
            ->assertJsonPath('data.meta.per_page', 15);
    }

    public function test_search_subject_and_status_filters(): void
    {
        Material::factory()->for($this->user)->ready()->create(['title' => 'Cell division', 'subject' => 'Biology']);
        Material::factory()->for($this->user)->failed()->create(['title' => 'Cell phones in history', 'subject' => 'History']);
        Material::factory()->for($this->user)->ready()->create(['title' => 'Optics', 'subject' => 'Physics', 'original_name' => 'light-and-lenses.pdf']);
        Material::factory()->for($this->user)->create(['title' => '100% exam tips', 'subject' => 'Physics']);

        $titles = fn (string $query) => collect($this->getJson('/api/v1/materials?'.$query, $this->auth)->assertOk()->json('data.items'))
            ->pluck('title')->sort()->values()->all();

        $this->assertSame(['Cell division', 'Cell phones in history'], $titles('search=cell'));
        $this->assertSame(['Optics'], $titles('search=lenses')); // original file name
        $this->assertSame(['Cell division'], $titles('search=cell&subject=Biology'));
        $this->assertSame(['Cell phones in history'], $titles('status=failed'));
        $this->assertSame(['100% exam tips', 'Optics'], $titles('subject=Physics'));
        // LIKE wildcards are matched literally.
        $this->assertSame(['100% exam tips'], $titles('search='.urlencode('100%')));
        $this->assertSame([], $titles('search=_'));
    }

    public function test_invalid_filters_are_rejected(): void
    {
        $this->assertApiEnvelope($this->getJson('/api/v1/materials?status=nope&per_page=500', $this->auth), false)
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['status', 'per_page']);
    }

    public function test_show_returns_details_and_a_preview(): void
    {
        $material = Material::factory()->for($this->user)->ready()->create(['extracted_text' => str_repeat('Enzymes speed up reactions. ', 100)]);

        $response = $this->getJson("/api/v1/materials/{$material->id}", $this->auth);

        $this->assertApiEnvelope($response, true)
            ->assertOk()
            ->assertJsonPath('data.material.id', $material->id)
            ->assertJsonPath('data.material.status', 'ready');

        $preview = $response->json('data.material.preview');
        $this->assertStringStartsWith('Enzymes speed up reactions.', $preview);
        $this->assertLessThanOrEqual(603, mb_strlen($preview)); // 600 + "..."
    }

    public function test_text_returns_the_full_text_when_ready(): void
    {
        $material = Material::factory()->for($this->user)->ready()->create(['extracted_text' => 'Full text here.', 'word_count' => 3, 'char_count' => 15]);

        $this->assertApiEnvelope($this->getJson("/api/v1/materials/{$material->id}/text", $this->auth), true)
            ->assertOk()
            ->assertJsonPath('data', [
                'material_id' => $material->id,
                'text' => 'Full text here.',
                'word_count' => 3,
                'char_count' => 15,
                'is_truncated' => false,
            ]);
    }

    public function test_text_is_409_until_ready(): void
    {
        $processing = Material::factory()->for($this->user)->processing()->create();
        $failed = Material::factory()->for($this->user)->failed()->create();

        $this->assertApiEnvelope($this->getJson("/api/v1/materials/{$processing->id}/text", $this->auth), false)
            ->assertConflict()
            ->assertJsonPath('message', 'The text is not available yet. Try again in a few seconds.');

        $this->getJson("/api/v1/materials/{$failed->id}/text", $this->auth)
            ->assertConflict()
            ->assertJsonPath('message', 'Text extraction failed: Could not extract text from the file.');
    }

    public function test_rename_title_and_subject(): void
    {
        $material = Material::factory()->for($this->user)->create(['title' => 'Old', 'subject' => 'Biology']);

        $this->assertApiEnvelope($this->patchJson("/api/v1/materials/{$material->id}", ['title' => '  New   title ', 'subject' => 'Chemistry'], $this->auth), true)
            ->assertOk()
            ->assertJsonPath('message', 'Material updated.')
            ->assertJsonPath('data.material.title', 'New title')
            ->assertJsonPath('data.material.subject', 'Chemistry');

        $this->patchJson("/api/v1/materials/{$material->id}", ['subject' => 'Physics'], $this->auth)
            ->assertOk()
            ->assertJsonPath('data.material.title', 'New title');
    }

    public function test_rename_validation(): void
    {
        $material = Material::factory()->for($this->user)->create();

        $this->patchJson("/api/v1/materials/{$material->id}", [], $this->auth)
            ->assertUnprocessable()->assertJsonValidationErrors('title');
        $this->patchJson("/api/v1/materials/{$material->id}", ['title' => '', 'subject' => str_repeat('x', 101)], $this->auth)
            ->assertUnprocessable()->assertJsonValidationErrors(['title', 'subject']);
        // Fields that cannot be changed are ignored.
        $this->patchJson("/api/v1/materials/{$material->id}", ['title' => 'Ok', 'status' => 'ready', 'user_id' => 999], $this->auth)
            ->assertOk()->assertJsonPath('data.material.status', 'uploaded');
    }

    public function test_delete_removes_the_row_and_the_file(): void
    {
        $this->post('/api/v1/materials', ['file' => $this->fixtureUpload('sample.pdf'), 'subject' => 'Biology'], $this->auth)->assertCreated();
        $material = Material::firstOrFail();
        Storage::disk('local')->assertExists($material->file_path);

        $this->assertApiEnvelope($this->deleteJson("/api/v1/materials/{$material->id}", [], $this->auth), true)
            ->assertOk()
            ->assertJsonPath('message', 'Material deleted.');

        $this->assertModelMissing($material);
        Storage::disk('local')->assertMissing($material->file_path);
        $this->getJson("/api/v1/materials/{$material->id}", $this->auth)->assertNotFound();
    }

    public function test_download_streams_the_original_file(): void
    {
        $this->post('/api/v1/materials', ['file' => $this->fixtureUpload('sample.pdf', 'My Notes.pdf'), 'subject' => 'Biology'], $this->auth)->assertCreated();
        $material = Material::firstOrFail();

        $response = $this->get("/api/v1/materials/{$material->id}/download", $this->auth);

        $response->assertOk()
            ->assertHeader('Content-Type', 'application/pdf')
            ->assertHeader('X-Content-Type-Options', 'nosniff')
            ->assertDownload('my-notes.pdf');
        $this->assertSame(file_get_contents(base_path('tests/Fixtures/sample.pdf')), $response->streamedContent());
    }

    public function test_download_of_pasted_text_is_404(): void
    {
        $material = Material::factory()->for($this->user)->plainText()->ready()->create();

        $this->assertApiEnvelope($this->getJson("/api/v1/materials/{$material->id}/download", $this->auth), false)
            ->assertNotFound()
            ->assertJsonPath('message', 'This material has no file to download.');
    }

    public function test_subjects_are_distinct_sorted_and_own_only(): void
    {
        Material::factory()->for($this->user)->create(['subject' => 'Physics']);
        Material::factory()->for($this->user)->create(['subject' => 'Biology']);
        Material::factory()->for($this->user)->create(['subject' => 'Physics']);
        Material::factory()->create(['subject' => 'Secret subject']);

        $this->assertApiEnvelope($this->getJson('/api/v1/subjects', $this->auth), true)
            ->assertOk()
            ->assertJsonPath('data.subjects', ['Biology', 'Physics']);
    }
}
