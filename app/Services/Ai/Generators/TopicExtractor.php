<?php

namespace App\Services\Ai\Generators;

use App\Exceptions\Ai\AiException;
use App\Models\Material;
use App\Models\User;
use App\Services\Ai\AiClient;
use App\Services\Ai\MaterialInput;
use App\Services\Ai\Prompts\TopicsPrompt;

/**
 * Topics of a material. Long materials: topics per chunk, merged in code
 * (case-insensitive duplicates removed, capped at the configured maximum).
 */
class TopicExtractor
{
    public function __construct(private readonly AiClient $ai) {}

    public function estimateCalls(MaterialInput $input): int
    {
        return $input->chunkCount();
    }

    /**
     * @return array{topics: list<string>, meta: GenerationMeta}
     *
     * @throws AiException
     */
    public function extract(Material $material, User $user, MaterialInput $input): array
    {
        $meta = new GenerationMeta($input);
        $all = [];

        foreach ($input->chunks as $i => $chunk) {
            $prompt = $input->isChunked()
                ? new TopicsPrompt($material->title, $material->subject, $chunk, $i + 1, $input->chunkCount())
                : new TopicsPrompt($material->title, $material->subject, $chunk);

            array_push($all, ...$meta->add($this->ai->run($prompt, $user, $material))->data['topics']);
        }

        $seen = [];
        $topics = [];
        foreach ($all as $name) {
            $key = mb_strtolower($name);
            if (! isset($seen[$key])) {
                $seen[$key] = true;
                $topics[] = $name;
            }
        }

        return [
            'topics' => array_slice($topics, 0, (int) config('studymate.ai.topics.max', 10)),
            'meta' => $meta,
        ];
    }
}
