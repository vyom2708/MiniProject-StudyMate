<?php

namespace Tests\Feature\Api\V1\Materials;

use App\Models\Material;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class UploadMaterialTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('local');
        $this->user = User::factory()->create();
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function upload(array $data, ?User $user = null)
    {
        return $this->post('/api/v1/materials', $data, $this->bearerFor($user ?? $this->user));
    }

    public function test_pdf_upload_is_stored_privately_and_extracted(): void
    {
        $response = $this->upload([
            'file' => $this->fixtureUpload('sample.pdf', 'Photosynthesis Notes.pdf'),
            'subject' => 'Biology',
        ]);

        $this->assertApiEnvelope($response, true)
            ->assertCreated()
            ->assertJsonPath('message', 'Material added.')
            ->assertJsonPath('data.material.title', 'Photosynthesis Notes')
            ->assertJsonPath('data.material.subject', 'Biology')
            ->assertJsonPath('data.material.source', 'pdf')
            ->assertJsonPath('data.material.status', 'ready')
            ->assertJsonPath('data.material.page_count', 2)
            ->assertJsonPath('data.material.is_truncated', false)
            ->assertJsonPath('data.material.has_file', true)
            ->assertJsonPath('data.material.original_name', 'Photosynthesis Notes.pdf')
            ->assertJsonMissingPath('data.material.file_path')
            ->assertJsonMissingPath('data.material.extracted_text');

        $this->assertStringStartsWith('Photosynthesis basics', $response->json('data.material.preview'));
        $this->assertGreaterThan(20, $response->json('data.material.word_count'));

        $material = Material::firstOrFail();
        // Private disk, per-user folder, random server-generated name.
        $this->assertMatchesRegularExpression('#^materials/'.$this->user->id.'/[A-Za-z0-9]{40}\.pdf$#', $material->file_path);
        Storage::disk('local')->assertExists($material->file_path);
        $this->assertSame($this->user->id, $material->user_id);
        $this->assertStringContainsString('Calvin cycle', $material->extracted_text);
    }

    public function test_txt_upload_is_extracted(): void
    {
        $response = $this->upload([
            'file' => $this->fixtureUpload('notes.txt'),
            'title' => 'Cells',
            'subject' => 'Biology',
        ]);

        $response->assertCreated()
            ->assertJsonPath('data.material.source', 'txt')
            ->assertJsonPath('data.material.status', 'ready')
            ->assertJsonPath('data.material.title', 'Cells')
            ->assertJsonPath('data.material.page_count', null);

        $this->assertStringEndsWith('.txt', Material::firstOrFail()->file_path);
    }

    public function test_pasted_text_becomes_a_material_without_a_file(): void
    {
        $response = $this->upload([
            'title' => 'Newton\'s laws',
            'subject' => 'Physics',
            'text' => "First law:\0 an object stays at rest   or in uniform motion\r\n\r\n\r\n\r\nunless acted on by a force.",
        ]);

        $response->assertCreated()
            ->assertJsonPath('data.material.source', 'paste')
            ->assertJsonPath('data.material.status', 'ready')
            ->assertJsonPath('data.material.has_file', false)
            ->assertJsonPath('data.material.original_name', null);

        $material = Material::firstOrFail();
        $this->assertNull($material->file_path);
        // Normalised: no null byte, collapsed spaces and blank lines.
        $this->assertSame("First law: an object stays at rest or in uniform motion\n\nunless acted on by a force.", $material->extracted_text);
        $this->assertSame(17, $material->word_count);
    }

    public function test_scanned_pdf_fails_with_a_clear_message(): void
    {
        $response = $this->upload([
            'file' => $this->fixtureUpload('scanned.pdf'),
            'subject' => 'History',
        ]);

        $response->assertCreated()
            ->assertJsonPath('data.material.status', 'failed')
            ->assertJsonPath('data.material.error_message', 'No readable text found (scanned PDF). OCR is not supported yet.')
            ->assertJsonPath('data.material.preview', null)
            ->assertJsonPath('message', 'Material saved, but its text could not be extracted.');

        // The file is kept so the student can still download it.
        Storage::disk('local')->assertExists(Material::firstOrFail()->file_path);
    }

    public function test_text_renamed_to_pdf_is_rejected(): void
    {
        $this->assertApiEnvelope($this->upload([
            'file' => $this->uploadFromString('Just some plain text pretending to be a PDF.', 'fake.pdf'),
            'subject' => 'Biology',
        ]), false)
            ->assertUnprocessable()
            ->assertJsonPath('errors.file.0', 'The file content does not match its .pdf extension.');

        $this->assertDatabaseCount('materials', 0);
        $this->assertEmpty(Storage::disk('local')->allFiles());
    }

    public function test_pdf_renamed_to_txt_is_rejected(): void
    {
        $this->upload(['file' => $this->fixtureUpload('sample.pdf', 'notes.txt'), 'subject' => 'Biology'])
            ->assertUnprocessable()
            ->assertJsonPath('errors.file.0', 'The file content does not match its .txt extension.');
    }

    public function test_disallowed_file_types_are_rejected(): void
    {
        $png = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg==');

        foreach (['photo.png' => $png, 'essay.docx' => 'PK fake', 'run.exe' => "MZ\x90\x00"] as $name => $content) {
            $this->upload(['file' => $this->uploadFromString($content, $name), 'subject' => 'Biology'])
                ->assertUnprocessable()
                ->assertJsonPath('errors.file.0', 'Only PDF and TXT files are allowed.');
        }

        $this->assertDatabaseCount('materials', 0);
    }

    public function test_oversized_file_is_rejected(): void
    {
        config(['studymate.materials.max_upload_mb' => 1]);

        $this->upload([
            'file' => $this->uploadFromString(str_repeat("A line of notes.\n", 70_000), 'big.txt'), // ~1.1 MB
            'subject' => 'Biology',
        ])
            ->assertUnprocessable()
            ->assertJsonPath('errors.file.0', 'The file may not be larger than 1 MB.');
    }

    public function test_empty_file_is_rejected(): void
    {
        $this->upload(['file' => $this->uploadFromString('', 'empty.txt'), 'subject' => 'Biology'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('file');
    }

    public function test_requires_a_file_or_text_and_a_subject(): void
    {
        $this->assertApiEnvelope($this->upload([]), false)
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['file', 'text', 'subject', 'title']);
    }

    public function test_file_and_text_together_are_rejected(): void
    {
        $this->upload([
            'file' => $this->fixtureUpload('notes.txt'),
            'text' => str_repeat('Some pasted words. ', 10),
            'title' => 'Both',
            'subject' => 'Biology',
        ])->assertUnprocessable()->assertJsonPath('errors.text.0', 'Send either a file or pasted text, not both.');
    }

    public function test_pasted_text_must_be_long_enough(): void
    {
        $this->upload(['title' => 'Short', 'subject' => 'Biology', 'text' => 'Too short.'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('text');
    }

    public function test_long_text_is_truncated_and_flagged(): void
    {
        config(['studymate.materials.max_extracted_chars' => 300]);

        $this->upload([
            'file' => $this->uploadFromString(str_repeat('Mitochondria make energy for the cell. ', 50), 'long.txt'),
            'subject' => 'Biology',
        ])
            ->assertCreated()
            ->assertJsonPath('data.material.status', 'ready')
            ->assertJsonPath('data.material.is_truncated', true);

        $material = Material::firstOrFail();
        $this->assertLessThanOrEqual(300, mb_strlen($material->extracted_text));
        $this->assertSame(mb_strlen($material->extracted_text), $material->char_count);
    }

    public function test_per_user_material_limit(): void
    {
        config(['studymate.materials.max_per_user' => 2]);
        Material::factory()->count(2)->for($this->user)->create();

        $this->upload(['file' => $this->fixtureUpload('notes.txt'), 'subject' => 'Biology'])
            ->assertUnprocessable()
            ->assertJsonPath('errors.material.0', 'You have reached the limit of 2 materials. Delete one to add a new one.');

        // Other students are not affected.
        $this->app['auth']->forgetGuards();
        $this->upload(['file' => $this->fixtureUpload('notes.txt'), 'subject' => 'Biology'], User::factory()->create())
            ->assertCreated();
    }

    public function test_client_cannot_choose_owner_or_status(): void
    {
        $victim = User::factory()->create();

        $this->upload([
            'file' => $this->fixtureUpload('scanned.pdf'),
            'subject' => 'Biology',
            'user_id' => $victim->id,
            'status' => 'ready',
        ])->assertCreated()->assertJsonPath('data.material.status', 'failed');

        $this->assertSame($this->user->id, Material::firstOrFail()->user_id);
    }

    public function test_uploads_are_rate_limited(): void
    {
        config(['studymate.materials.uploads_per_minute' => 2]);
        $headers = $this->bearerFor($this->user);
        $data = fn () => ['file' => $this->fixtureUpload('notes.txt'), 'subject' => 'Biology'];

        $this->post('/api/v1/materials', $data(), $headers)->assertCreated();
        $this->post('/api/v1/materials', $data(), $headers)->assertCreated();

        $this->assertApiEnvelope($this->post('/api/v1/materials', $data(), $headers), false)
            ->assertTooManyRequests()
            ->assertHeader('Retry-After');
    }

    public function test_requires_authentication(): void
    {
        $this->postJson('/api/v1/materials', [])->assertUnauthorized();
    }
}
