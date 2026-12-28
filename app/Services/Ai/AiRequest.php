<?php

namespace App\Services\Ai;

/**
 * One request to the AI provider: system rules, the user prompt (which embeds
 * the delimited material) and the JSON schema the answer must follow.
 */
final readonly class AiRequest
{
    /**
     * @param  array<string, mixed>  $schema  JSON Schema of the expected answer
     */
    public function __construct(
        public string $system,
        public string $prompt,
        public array $schema,
        public ?int $maxOutputTokens = null,
        public ?float $temperature = null,
    ) {}
}
