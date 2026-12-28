<?php

namespace Tests\Feature\Api\V1\Materials;

use App\Models\Material;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Another student's material must be indistinguishable from one that does
 * not exist, on every endpoint, API and website.
 */
class MaterialOwnershipTest extends TestCase
{
    use RefreshDatabase;

    private User $intruder;

    private Material $material;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('local');
        Storage::disk('local')->put('materials/1/secret.pdf', 'secret');

        $this->material = Material::factory()->ready()->create([
            'title' => 'Owner secret',
            'file_path' => 'materials/1/secret.pdf',
        ]);
        $this->intruder = User::factory()->create();
    }

    /**
     * @return array<string, array{0: string, 1: string}>
     */
    public static function apiEndpoints(): array
    {
        return [
            'show' => ['GET', '/api/v1/materials/{id}'],
            'text' => ['GET', '/api/v1/materials/{id}/text'],
            'download' => ['GET', '/api/v1/materials/{id}/download'],
            'update' => ['PATCH', '/api/v1/materials/{id}'],
            'delete' => ['DELETE', '/api/v1/materials/{id}'],
        ];
    }

    #[DataProvider('apiEndpoints')]
    public function test_api_returns_the_same_404_as_a_missing_material(string $method, string $uri): void
    {
        $auth = $this->bearerFor($this->intruder);
        $body = ['title' => 'Hacked', 'subject' => 'Hacked'];

        $foreign = $this->json($method, str_replace('{id}', (string) $this->material->id, $uri), $body, $auth);
        $missing = $this->json($method, str_replace('{id}', '999999', $uri), $body, $auth);

        $this->assertApiEnvelope($foreign, false)->assertNotFound()->assertJsonPath('message', 'Resource not found.');
        $this->assertSame($missing->json(), $foreign->json());
        $this->assertSame(404, $missing->status());

        // Nothing changed.
        $this->assertModelExists($this->material);
        $this->assertSame('Owner secret', $this->material->fresh()->title);
        Storage::disk('local')->assertExists('materials/1/secret.pdf');
    }

    public function test_api_list_and_subjects_never_include_other_users_materials(): void
    {
        $auth = $this->bearerFor($this->intruder);

        $this->getJson('/api/v1/materials?search=secret', $auth)->assertOk()->assertJsonPath('data.meta.total', 0);
        $this->getJson('/api/v1/subjects', $auth)->assertOk()->assertJsonPath('data.subjects', []);
    }

    /**
     * @return array<string, array{0: string, 1: string}>
     */
    public static function webEndpoints(): array
    {
        return [
            'show' => ['GET', '/materials/{id}'],
            'text' => ['GET', '/materials/{id}/text'],
            'download' => ['GET', '/materials/{id}/download'],
            'update' => ['PATCH', '/materials/{id}'],
            'delete' => ['DELETE', '/materials/{id}'],
        ];
    }

    #[DataProvider('webEndpoints')]
    public function test_website_returns_404_for_other_users_materials(string $method, string $uri): void
    {
        $this->actingAs($this->intruder)
            ->call($method, str_replace('{id}', (string) $this->material->id, $uri), ['title' => 'Hacked', 'subject' => 'Hacked'])
            ->assertNotFound();

        $this->assertModelExists($this->material);
        $this->assertSame('Owner secret', $this->material->fresh()->title);
    }

    public function test_website_status_polling_only_reports_own_materials(): void
    {
        $own = Material::factory()->for($this->intruder)->processing()->create();

        $this->actingAs($this->intruder)
            ->getJson('/materials/statuses?ids[]='.$own->id.'&ids[]='.$this->material->id)
            ->assertOk()
            ->assertExactJson(['statuses' => [(string) $own->id => 'processing']]);
    }
}
