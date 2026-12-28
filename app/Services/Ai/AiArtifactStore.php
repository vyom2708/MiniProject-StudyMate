<?php

namespace App\Services\Ai;

use App\Enums\AiArtifactType;
use App\Enums\AiGenerationStatus;
use App\Models\AiGeneration;
use App\Models\Flashcard;
use App\Models\Material;
use App\Models\Quiz;
use App\Models\Summary;
use App\Models\Topic;
use App\Models\User;
use App\Services\Ai\Generators\GenerationMeta;
use Illuminate\Support\Facades\DB;

/**
 * Saves AI results and generation statuses. A new result replaces the old
 * one in one transaction, so a failed regeneration never loses what was there.
 */
class AiArtifactStore
{
    /**
     * @param  array{paragraphs: list<string>, key_points: list<string>, key_terms: list<array{term: string, definition: string}>, topics: list<string>}  $data
     */
    public function saveSummary(AiGeneration $generation, Material $material, User $user, array $data, GenerationMeta $meta): void
    {
        DB::transaction(function () use ($generation, $material, $user, $data, $meta) {
            $summary = Summary::query()->where('material_id', $material->id)->first() ?? new Summary;
            $summary->fill([
                'material_id' => $material->id,
                'summary' => implode("\n\n", $data['paragraphs']),
                'key_points' => $data['key_points'],
                'key_terms' => $data['key_terms'],
                'provider' => $meta->provider,
                'model' => mb_substr($meta->model, 0, 100),
            ])->forceFill(['user_id' => $user->id])->save();

            // Topics are set once per material (the first AI run), so later
            // quizzes and progress keep pointing at the same topics.
            if ($data['topics'] !== [] && ! $material->topics()->exists()) {
                $this->saveTopics($material, $user, $data['topics'], $meta);
            }

            $this->markReady($generation, $meta);
        });
    }

    /**
     * Link the material to these topics (created per student + subject if new).
     *
     * @param  list<string>  $names
     */
    public function saveTopics(Material $material, User $user, array $names, GenerationMeta $meta): void
    {
        DB::transaction(function () use ($material, $user, $names, $meta) {
            $links = [];
            foreach (array_values($names) as $position => $name) {
                $links[$this->findOrCreateTopic($material, $user, $name)->id] = ['position' => $position];
            }

            $material->topics()->sync($links);

            $generation = $this->row($material, $user, AiArtifactType::Topics);
            $this->markReady($generation, $meta);
        });
    }

    /**
     * Save the questions of a quiz and mark it ready. Does nothing if the quiz
     * was deleted or restarted while the AI was working.
     *
     * @param  list<array{text: string, options: list<string>, correct_index: int, explanation: string, difficulty: string, topic: string}>  $questions
     */
    public function saveQuiz(Quiz $quiz, Material $material, User $user, array $questions, GenerationMeta $meta, int $extraCalls = 0): void
    {
        DB::transaction(function () use ($quiz, $material, $user, $questions, $meta, $extraCalls) {
            $quiz = Quiz::query()->lockForUpdate()->find($quiz->id);

            if ($quiz === null || $quiz->status !== AiGenerationStatus::Generating) {
                return;
            }

            $topics = $material->topics()->get()->keyBy(fn (Topic $t) => mb_strtolower($t->name));
            $position = (int) $topics->max('pivot.position');

            foreach ($questions as $i => $question) {
                $key = mb_strtolower($question['topic']);

                // A topic the material does not have yet: create and link it.
                if (! $topics->has($key)) {
                    $topic = $this->findOrCreateTopic($material, $user, $question['topic']);
                    $material->topics()->syncWithoutDetaching([$topic->id => ['position' => ++$position]]);
                    $topics->put($key, $topic);
                }

                $quiz->questions()->create([
                    'topic_id' => $topics->get($key)->id,
                    'position' => $i + 1,
                    'text' => $question['text'],
                    'options' => $question['options'],
                    'correct_index' => $question['correct_index'],
                    'explanation' => $question['explanation'],
                    'difficulty' => $question['difficulty'],
                ]);
            }

            $quiz->question_count = count($questions);
            $this->markReady($quiz, $meta, $extraCalls);
        });
    }

    /**
     * @param  list<array{front: string, back: string, topic: ?string}>  $cards
     */
    public function replaceFlashcards(AiGeneration $generation, Material $material, User $user, array $cards, GenerationMeta $meta, int $extraCalls = 0): void
    {
        DB::transaction(function () use ($generation, $material, $user, $cards, $meta, $extraCalls) {
            $topicIds = $material->topics()->get()
                ->mapWithKeys(fn (Topic $t) => [mb_strtolower($t->name) => $t->id]);

            $material->flashcards()->delete();

            foreach ($cards as $card) {
                (new Flashcard([
                    'material_id' => $material->id,
                    'topic_id' => $card['topic'] !== null ? $topicIds->get(mb_strtolower($card['topic'])) : null,
                    'front' => $card['front'],
                    'back' => $card['back'],
                    'due_at' => now(),
                ]))->forceFill(['user_id' => $user->id])->save();
            }

            $this->markReady($generation, $meta, $extraCalls);
        });
    }

    public function markReady(AiGeneration|Quiz $generation, GenerationMeta $meta, int $extraCalls = 0): void
    {
        $columns = $meta->toColumns();
        $columns['request_count'] += $extraCalls;

        $generation->forceFill($columns + [
            'status' => AiGenerationStatus::Ready,
            'error_code' => null,
            'error_message' => null,
            'generated_at' => now(),
            'finished_at' => now(),
        ])->save();
    }

    public function markFailed(AiGeneration|Quiz $generation, string $code, string $message): void
    {
        $generation->forceFill([
            'status' => AiGenerationStatus::Failed,
            'error_code' => mb_substr($code, 0, 50),
            'error_message' => mb_substr($message, 0, 500),
            'finished_at' => now(),
        ])->save();
    }

    /**
     * Topics are unique per student + subject + name (compared without case).
     */
    private function findOrCreateTopic(Material $material, User $user, string $name): Topic
    {
        $scope = Topic::query()->where('user_id', $user->id)->where('subject', $material->subject);

        $topic = (clone $scope)->where('name', $name)->first()
            ?? $scope->get()->first(fn (Topic $t) => mb_strtolower($t->name) === mb_strtolower($name));

        if ($topic === null) {
            $topic = new Topic(['material_id' => $material->id, 'subject' => $material->subject, 'name' => $name]);
            $topic->forceFill(['user_id' => $user->id])->save();
        }

        return $topic;
    }

    /**
     * The material's generation row of this type (created if missing).
     */
    public function row(Material $material, User $user, AiArtifactType $type): AiGeneration
    {
        $generation = AiGeneration::query()
            ->where('material_id', $material->id)
            ->where('type', $type)
            ->first();

        if ($generation === null) {
            $generation = new AiGeneration(['type' => $type]);
            $generation->forceFill(['user_id' => $user->id, 'material_id' => $material->id, 'status' => AiGenerationStatus::Pending]);
        }

        return $generation;
    }
}
