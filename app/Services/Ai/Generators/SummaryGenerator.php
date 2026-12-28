<?php

namespace App\Services\Ai\Generators;

use App\Exceptions\Ai\AiException;
use App\Models\Material;
use App\Models\User;
use App\Services\Ai\AiClient;
use App\Services\Ai\MaterialInput;
use App\Services\Ai\Prompts\SummaryCombinePrompt;
use App\Services\Ai\Prompts\SummaryPrompt;

/**
 * Summary, key points, key terms and topics of a material. A material longer
 * than one chunk is summarised map-reduce style: notes per chunk, then one
 * combine request.
 */
class SummaryGenerator
{
    public function __construct(private readonly AiClient $ai) {}

    /**
     * Provider calls this will need (before malformed-output retries).
     */
    public function estimateCalls(MaterialInput $input): int
    {
        return $input->isChunked() ? $input->chunkCount() + 1 : 1;
    }

    /**
     * @return array{data: array{paragraphs: list<string>, key_points: list<string>, key_terms: list<array{term: string, definition: string}>, topics: list<string>}, meta: GenerationMeta}
     *
     * @throws AiException
     */
    public function generate(Material $material, User $user, MaterialInput $input): array
    {
        $meta = new GenerationMeta($input);

        if (! $input->isChunked()) {
            $result = $meta->add($this->ai->run(
                new SummaryPrompt($material->title, $material->subject, $input->chunks[0]),
                $user,
                $material,
            ));

            return ['data' => $result->data, 'meta' => $meta];
        }

        $notes = [];
        foreach ($input->chunks as $i => $chunk) {
            $notes[] = $meta->add($this->ai->run(
                new SummaryPrompt($material->title, $material->subject, $chunk, $i + 1, $input->chunkCount()),
                $user,
                $material,
            ))->data;
        }

        $result = $meta->add($this->ai->run(
            new SummaryCombinePrompt($material->title, $material->subject, $notes),
            $user,
            $material,
        ));

        return ['data' => $result->data, 'meta' => $meta];
    }
}
