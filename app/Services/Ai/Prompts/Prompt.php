<?php

namespace App\Services\Ai\Prompts;

use App\Enums\AiFeature;
use App\Exceptions\Ai\AiMalformedOutputException;

/**
 * One AI task: its system rules, the user prompt (with the material wrapped
 * in delimiters), the JSON schema of the answer, and the validation of the
 * decoded answer. All prompt text lives in these classes.
 */
abstract class Prompt
{
    abstract public function feature(): AiFeature;

    abstract public function system(): string;

    abstract public function user(): string;

    /**
     * JSON Schema sent as the response schema (structured output).
     *
     * @return array<string, mixed>
     */
    abstract public function schema(): array;

    /**
     * Output token budget, or null for AI_MAX_OUTPUT_TOKENS. Only prompts whose
     * answer grows with the request (many questions) need their own.
     */
    public function maxOutputTokens(): ?int
    {
        return null;
    }

    /**
     * Check the decoded answer and return it normalised (trimmed strings,
     * duplicates removed). The provider does not enforce lengths, so this is
     * the real contract.
     *
     * @param  array<mixed>  $data
     * @return array<string, mixed>
     *
     * @throws AiMalformedOutputException
     */
    abstract public function validate(array $data): array;
}
