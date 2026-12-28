<?php

namespace App\Services\Ai\Generators;

use App\Services\Ai\AiResult;
use App\Services\Ai\MaterialInput;

/**
 * What was sent and who answered, stored on the ai_generations row.
 */
final class GenerationMeta
{
    public string $provider = '';

    public string $model = '';

    public int $calls = 0;

    public function __construct(public readonly MaterialInput $input) {}

    public function add(AiResult $result): AiResult
    {
        $this->provider = $result->provider;
        $this->model = $result->model;
        $this->calls += $result->calls;

        return $result;
    }

    /**
     * Columns for ai_generations.
     *
     * @return array<string, mixed>
     */
    public function toColumns(): array
    {
        return [
            'provider' => $this->provider,
            'model' => mb_substr($this->model, 0, 100),
            'input_chars' => $this->input->inputChars,
            'source_chars' => $this->input->sourceChars,
            'is_partial' => $this->input->isPartial,
            'chunk_count' => $this->input->chunkCount(),
            'request_count' => $this->calls,
        ];
    }
}
