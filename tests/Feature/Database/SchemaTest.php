<?php

namespace Tests\Feature\Database;

use App\Models\AiUsageLog;
use App\Models\AttemptAnswer;
use App\Models\Flashcard;
use App\Models\Material;
use App\Models\Question;
use App\Models\QuizAttempt;
use App\Models\RevisionTask;
use App\Models\Summary;
use App\Models\Topic;
use App\Models\TopicPerformance;
use App\Models\User;
use Illuminate\Database\Eloquent\MassAssignmentException;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SchemaTest extends TestCase
{
    use RefreshDatabase;

    public function test_every_factory_creates_a_consistent_record(): void
    {
        $summary = Summary::factory()->create();
        $flashcard = Flashcard::factory()->create();
        $answer = AttemptAnswer::factory()->create();
        $performance = TopicPerformance::factory()->create();
        $task = RevisionTask::factory()->create();
        $log = AiUsageLog::factory()->create();
        $topic = Topic::factory()->withMaterial()->create();

        // Child records belong to the same user as their parents.
        $this->assertSame($summary->user_id, $summary->material->user_id);
        $this->assertSame($flashcard->user_id, $flashcard->material->user_id);
        $this->assertSame($answer->attempt->quiz_id, $answer->question->quiz_id);
        $this->assertSame($performance->user_id, $performance->topic->user_id);
        $this->assertSame($task->user_id, $task->topic->user_id);
        $this->assertSame($topic->user_id, $topic->material->user_id);
        $this->assertIsArray($summary->key_points);
        $this->assertNotNull($log->user);
    }

    public function test_deleting_a_user_cascades_to_their_data(): void
    {
        $user = User::factory()->create();
        $material = Material::factory()->for($user)->create();
        Topic::factory()->for($user)->create(['material_id' => $material->id]);
        $attempt = QuizAttempt::factory()->for($user)->create();
        AiUsageLog::factory()->for($user)->create();

        $user->delete();

        $this->assertDatabaseCount('materials', 0);
        $this->assertDatabaseCount('topics', 0);
        $this->assertDatabaseCount('quizzes', 0);
        $this->assertModelMissing($attempt);
        // Usage logs are kept for cost reporting, detached from the user.
        $this->assertDatabaseHas('ai_usage_logs', ['user_id' => null]);
    }

    public function test_deleting_a_material_keeps_topics_and_quiz_history(): void
    {
        $material = Material::factory()->create();
        $topic = Topic::factory()->for($material->user)->create(['material_id' => $material->id]);
        $attempt = QuizAttempt::factory()->for($material->user)->create();
        $attempt->quiz->update(['material_id' => $material->id]);
        Question::factory()->for($attempt->quiz)->create(['topic_id' => $topic->id]);

        $material->delete();

        $this->assertNull($topic->fresh()->material_id);
        $this->assertNull($attempt->quiz->fresh()->material_id);
        $this->assertModelExists($attempt);
        $this->assertDatabaseCount('questions', 1);
    }

    public function test_client_uuid_is_unique_per_user(): void
    {
        $attempt = QuizAttempt::factory()->create();

        $this->expectException(QueryException::class);

        QuizAttempt::factory()->for($attempt->user)->create([
            'quiz_id' => $attempt->quiz_id,
            'client_uuid' => $attempt->client_uuid,
        ]);
    }

    public function test_user_id_is_not_mass_assignable(): void
    {
        $owner = User::factory()->create();
        $attacker = User::factory()->create();

        $material = $owner->materials()->make();

        $this->expectException(MassAssignmentException::class);
        $material->fill(['title' => 'x', 'user_id' => $attacker->id]);
    }
}
