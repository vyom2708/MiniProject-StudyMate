<?php

namespace App\Jobs;

use App\Models\AiGeneration;
use App\Models\Material;
use App\Models\User;
use App\Services\Ai\AiArtifactStore;
use App\Services\Ai\Generators\FlashcardGenerator;
use App\Services\Ai\Generators\TopicExtractor;
use App\Services\Ai\MaterialInput;

/**
 * A flashcard set (replaces the previous one). Extracts the material's topics
 * first if no AI run has done that yet, so every card can carry a topic.
 */
class GenerateFlashcards extends GenerateAiArtifact
{
    protected function generate(AiGeneration $generation, Material $material, User $user, AiArtifactStore $store): void
    {
        $input = MaterialInput::fromMaterial($material);
        $topics = $material->topics()->pluck('name')->all();
        $topicCalls = 0;

        if ($topics === []) {
            $extracted = app(TopicExtractor::class)->extract($material, $user, $input);
            $store->saveTopics($material, $user, $extracted['topics'], $extracted['meta']);
            $topics = $extracted['topics'];
            $topicCalls = $extracted['meta']->calls;
        }

        $count = $generation->requestedCount() ?? (int) config('studymate.ai.flashcards.default', 10);
        $result = app(FlashcardGenerator::class)->generate($material, $user, $input, $count, $topics);

        $store->replaceFlashcards($generation, $material, $user, $result['cards'], $result['meta'], $topicCalls);
    }
}
