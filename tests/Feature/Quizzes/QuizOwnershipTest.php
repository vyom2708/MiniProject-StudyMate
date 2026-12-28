<?php

namespace Tests\Feature\Quizzes;

use App\Models\Material;
use App\Models\Quiz;
use App\Models\QuizAttempt;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * Another student's quiz or attempt is a 404 everywhere, exactly like a
 * missing one, and nothing about it changes.
 */
class QuizOwnershipTest extends TestCase
{
    use RefreshDatabase;

    private Quiz $quiz;

    private QuizAttempt $attempt;

    private Material $material;

    private User $stranger;

    protected function setUp(): void
    {
        parent::setUp();
        $this->quiz = Quiz::factory()->withQuestions(5)->create(['title' => 'Private quiz']);
        $this->material = $this->quiz->material;
        $this->attempt = QuizAttempt::factory()->submitted()->for($this->quiz->user)->for($this->quiz)->create();
        $this->stranger = User::factory()->create();
        Http::fake();
    }

    /**
     * @return list<array{string, string}>
     */
    private function endpoints(string $quiz, string $attempt, string $material): array
    {
        return [
            ['POST', "/materials/{$material}/quizzes"],
            ['GET', "/quizzes/{$quiz}"],
            ['DELETE', "/quizzes/{$quiz}"],
            ['POST', "/quizzes/{$quiz}/retry"],
            ['POST', "/quizzes/{$quiz}/attempts"],
            ['GET', "/attempts/{$attempt}"],
        ];
    }

    public function test_api_returns_the_same_404_for_foreign_and_missing_ids(): void
    {
        $headers = $this->bearerFor($this->stranger);
        $own = $this->endpoints($this->quiz->id, $this->attempt->id, $this->material->id);
        $missing = $this->endpoints('999999', '999999', '999999');
        $own[] = ['GET', "/quizzes/{$this->quiz->id}/attempts"];
        $missing[] = ['GET', '/quizzes/999999/attempts'];

        foreach ($own as $i => [$method, $path]) {
            $foreign = $this->assertApiEnvelope($this->withHeaders($headers)->json($method, '/api/v1'.$path), false)->assertNotFound();
            $gone = $this->withHeaders($headers)->json($method, '/api/v1'.$missing[$i][1])->assertNotFound();
            $this->assertSame($gone->getContent(), $foreign->getContent(), $path);
        }

        $this->withHeaders($headers)->getJson('/api/v1/quizzes?material_id='.$this->material->id)->assertJsonPath('data.meta.total', 0);
        $this->withHeaders($headers)->getJson('/api/v1/attempts')->assertJsonPath('data.meta.total', 0);
        $this->assertNothingChanged();
    }

    public function test_website_returns_404_for_foreign_quizzes(): void
    {
        foreach ($this->endpoints($this->quiz->id, $this->attempt->id, $this->material->id) as [$method, $path]) {
            $this->actingAs($this->stranger)->call($method, $path)->assertNotFound()->assertDontSee('Private quiz');
        }

        $this->actingAs($this->stranger)->get('/quizzes')->assertOk()->assertDontSee('Private quiz');
        $this->actingAs($this->stranger)->get('/quizzes?tab=history')->assertOk()->assertDontSee('Private quiz');
        $this->actingAs($this->stranger)->getJson('/quizzes/statuses?ids[]='.$this->quiz->id)->assertExactJson(['statuses' => []]);
        $this->assertNothingChanged();
    }

    public function test_guests_are_refused(): void
    {
        foreach ($this->endpoints($this->quiz->id, $this->attempt->id, $this->material->id) as [$method, $path]) {
            $this->json($method, '/api/v1'.$path)->assertUnauthorized();
            $this->call($method, $path)->assertRedirect(route('login'));
        }
        $this->getJson('/api/v1/quizzes')->assertUnauthorized();
        $this->getJson('/api/v1/attempts')->assertUnauthorized();
    }

    private function assertNothingChanged(): void
    {
        $this->assertModelExists($this->quiz);
        $this->assertSame(1, Quiz::count());
        $this->assertSame(1, QuizAttempt::count());
        Http::assertNothingSent();
    }
}
