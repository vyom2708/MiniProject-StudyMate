<?php

namespace Tests\Feature\Web;

use App\Models\Material;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class MaterialPagesTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('local');
        $this->user = User::factory()->create(['name' => 'Asha Patel']);
    }

    public function test_guests_cannot_see_materials(): void
    {
        $this->get('/materials')->assertRedirect(route('login'));
        $this->get('/materials/create')->assertRedirect(route('login'));
    }

    public function test_empty_library_shows_the_empty_state(): void
    {
        $this->actingAs($this->user)->get('/materials')
            ->assertOk()
            ->assertSee('No materials yet')
            ->assertSee(route('materials.create'));
    }

    public function test_list_shows_own_materials_with_status_and_filters(): void
    {
        Material::factory()->for($this->user)->ready()->create(['title' => 'Cell division', 'subject' => 'Biology']);
        Material::factory()->for($this->user)->failed()->create(['title' => 'Optics', 'subject' => 'Physics']);
        Material::factory()->create(['title' => 'Someone else']);

        $this->actingAs($this->user)->get('/materials')
            ->assertOk()
            ->assertSee('Cell division')
            ->assertSee('Optics')
            ->assertSee('Ready')
            ->assertSee('Failed')
            ->assertDontSee('Someone else');

        $this->actingAs($this->user)->get('/materials?subject=Physics')
            ->assertOk()->assertSee('Optics')->assertDontSee('Cell division');

        $this->actingAs($this->user)->get('/materials?search=nothing-like-this')
            ->assertOk()->assertSee('No materials match your filters');

        // Bad filter values are ignored instead of erroring.
        $this->actingAs($this->user)->get('/materials?status=bogus&per_page=9999&page=-3')
            ->assertOk()->assertSee('Cell division');
    }

    public function test_list_is_paginated(): void
    {
        Material::factory()->count(14)->for($this->user)->create();

        $this->actingAs($this->user)->get('/materials')
            ->assertOk()
            ->assertSee('14 materials')
            ->assertSee('aria-label="Pagination"', false)
            ->assertSee('materials?page=2', false);
    }

    public function test_create_page_renders_both_tabs(): void
    {
        $this->actingAs($this->user)->get('/materials/create')
            ->assertOk()
            ->assertSee('Upload file')
            ->assertSee('Paste text')
            ->assertSee('enctype="multipart/form-data"', false)
            ->assertSee('PDF or TXT, up to 10 MB');
    }

    public function test_upload_form_post_redirects_to_the_material(): void
    {
        $response = $this->actingAs($this->user)->post('/materials', [
            'file' => $this->fixtureUpload('sample.pdf', 'Photosynthesis.pdf'),
            'subject' => 'Biology',
        ]);

        $material = Material::firstOrFail();
        $response->assertRedirect(route('materials.show', $material))
            ->assertSessionHas('toast', ['type' => 'success', 'message' => 'Material added and ready to study.']);
        $this->assertSame('Photosynthesis', $material->title);
    }

    public function test_upload_via_xhr_returns_the_redirect_url(): void
    {
        $this->actingAs($this->user)
            ->post('/materials', ['file' => $this->fixtureUpload('notes.txt'), 'subject' => 'Biology'], ['Accept' => 'application/json'])
            ->assertOk()
            ->assertJson(['redirect' => route('materials.show', Material::firstOrFail())]);
    }

    public function test_upload_validation_errors_for_xhr_and_form(): void
    {
        $this->actingAs($this->user)
            ->post('/materials', ['file' => $this->uploadFromString('not a pdf', 'x.pdf'), 'subject' => ''], ['Accept' => 'application/json'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['file', 'subject']);

        $this->actingAs($this->user)->from('/materials/create')
            ->post('/materials', ['title' => 'Notes', 'subject' => 'Biology', 'text' => 'short'])
            ->assertRedirect('/materials/create')
            ->assertSessionHasErrors('text');

        $this->assertDatabaseCount('materials', 0);
    }

    public function test_paste_text_form_creates_a_material(): void
    {
        $this->actingAs($this->user)->post('/materials', [
            'title' => 'Thermodynamics',
            'subject' => 'Physics',
            'text' => str_repeat('Energy cannot be created or destroyed. ', 5),
        ])->assertRedirect();

        $this->assertDatabaseHas('materials', ['title' => 'Thermodynamics', 'source' => 'paste', 'status' => 'ready', 'user_id' => $this->user->id]);
    }

    public function test_show_page_displays_details_preview_and_actions(): void
    {
        Storage::disk('local')->put('materials/x/file.pdf', 'pdf');
        $material = Material::factory()->for($this->user)->ready()->create([
            'title' => 'Genetics',
            'file_path' => 'materials/x/file.pdf',
            'original_name' => 'genetics-notes.pdf',
            'extracted_text' => 'DNA carries genetic information.',
            'word_count' => 4,
        ]);

        $this->actingAs($this->user)->get(route('materials.show', $material))
            ->assertOk()
            ->assertSee('Genetics')
            ->assertSee('DNA carries genetic information.')
            ->assertSee('genetics-notes.pdf')
            ->assertSee(route('materials.download', $material))
            ->assertSee(route('materials.text', $material))
            ->assertSee('Delete this material?');
    }

    public function test_failed_and_processing_states_are_explained(): void
    {
        $failed = Material::factory()->for($this->user)->create([
            'status' => 'failed',
            'error_message' => 'No readable text found (scanned PDF). OCR is not supported yet.',
        ]);
        $pending = Material::factory()->for($this->user)->processing()->create();

        $this->actingAs($this->user)->get(route('materials.show', $failed))
            ->assertOk()
            ->assertSee('No readable text found (scanned PDF). OCR is not supported yet.');

        $this->actingAs($this->user)->get(route('materials.show', $pending))
            ->assertOk()
            ->assertSee('Extracting text')
            ->assertSee('statusPoller', false);
    }

    public function test_user_content_is_escaped(): void
    {
        $material = Material::factory()->for($this->user)->ready()->create([
            'title' => '<script>alert(1)</script>',
            'extracted_text' => '<img src=x onerror=alert(2)>',
        ]);

        $this->actingAs($this->user)->get(route('materials.show', $material))
            ->assertOk()
            ->assertDontSee('<script>alert(1)</script>', false)
            ->assertSee('&lt;script&gt;alert(1)&lt;/script&gt;', false)
            ->assertDontSee('<img src=x', false);

        $this->actingAs($this->user)->get(route('materials.index'))
            ->assertDontSee('<script>alert(1)</script>', false);
    }

    public function test_full_text_page(): void
    {
        $ready = Material::factory()->for($this->user)->ready()->create(['extracted_text' => 'The whole text.']);
        $pending = Material::factory()->for($this->user)->processing()->create();

        $this->actingAs($this->user)->get(route('materials.text', $ready))->assertOk()->assertSee('The whole text.');
        $this->actingAs($this->user)->get(route('materials.text', $pending))->assertNotFound();
    }

    public function test_rename(): void
    {
        $material = Material::factory()->for($this->user)->create(['title' => 'Old', 'subject' => 'Biology']);

        $this->actingAs($this->user)
            ->patch(route('materials.update', $material), ['title' => 'New title', 'subject' => 'Chemistry'])
            ->assertRedirect(route('materials.show', $material))
            ->assertSessionHas('toast');

        $this->assertSame('New title', $material->fresh()->title);
        $this->assertSame('Chemistry', $material->fresh()->subject);

        $this->actingAs($this->user)->from(route('materials.show', $material))
            ->patch(route('materials.update', $material), ['title' => ''])
            ->assertSessionHasErrors('title');
    }

    public function test_delete_removes_row_and_file(): void
    {
        Storage::disk('local')->put('materials/1/a.pdf', 'pdf');
        $material = Material::factory()->for($this->user)->create(['file_path' => 'materials/1/a.pdf']);

        $this->actingAs($this->user)->delete(route('materials.destroy', $material))
            ->assertRedirect(route('materials.index'));

        $this->assertModelMissing($material);
        Storage::disk('local')->assertMissing('materials/1/a.pdf');
    }

    public function test_download(): void
    {
        Storage::disk('local')->put('materials/1/a.txt', 'hello notes');
        $material = Material::factory()->for($this->user)->create([
            'source' => 'txt', 'file_path' => 'materials/1/a.txt', 'original_name' => 'My Notes.txt',
        ]);
        $pasted = Material::factory()->for($this->user)->plainText()->create();

        $response = $this->actingAs($this->user)->get(route('materials.download', $material));
        $response->assertOk()->assertDownload('my-notes.txt');
        $this->assertSame('hello notes', $response->streamedContent());

        $this->actingAs($this->user)->get(route('materials.download', $pasted))->assertNotFound();
    }

    public function test_private_files_are_not_reachable_through_a_storage_url(): void
    {
        Storage::disk('local')->put('materials/1/a.pdf', 'secret');

        $this->actingAs($this->user)->get('/storage/materials/1/a.pdf')->assertNotFound();
    }

    public function test_dashboard_shows_material_stats_and_recent_items(): void
    {
        Material::factory()->for($this->user)->ready()->create(['title' => 'Ready one']);
        Material::factory()->for($this->user)->processing()->create(['title' => 'Busy one']);

        $this->actingAs($this->user)->get('/dashboard')
            ->assertOk()
            ->assertSee('Hi, Asha')
            ->assertSeeInOrder(['1 ready to study', 'Taken so far', 'Average accuracy', 'Take a quiz to see it', 'Due today or overdue'])
            ->assertSee('Processing')
            ->assertSee('Recent materials')
            ->assertSee('Ready one')
            ->assertSee('Busy one')
            ->assertDontSee('Your library is empty');
    }

    public function test_sidebar_marks_unbuilt_sections_as_coming_soon(): void
    {
        $this->actingAs($this->user)->get('/materials')
            ->assertOk()
            ->assertSee('Study Lab')
            ->assertSee('coming soon')
            ->assertSee('aria-current="page"', false);
    }
}
