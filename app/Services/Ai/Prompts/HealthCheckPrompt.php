<?php

namespace App\Services\Ai\Prompts;

use App\Enums\AiFeature;
use App\Exceptions\Ai\AiMalformedOutputException;

/**
 * Tiny structured-output request for `php artisan studymate:ai-check`.
 */
class HealthCheckPrompt extends Prompt
{
    public function feature(): AiFeature
    {
        return AiFeature::HealthCheck;
    }

    public function system(): string
    {
        return 'You are a connectivity check. Answer only with JSON that matches the response schema.';
    }

    public function user(): string
    {
        return 'Set "ok" to true and "reply" to the word "pong".';
    }

    public function schema(): array
    {
        return [
            'type' => 'object',
            'properties' => [
                'ok' => ['type' => 'boolean'],
                'reply' => ['type' => 'string'],
            ],
            'required' => ['ok', 'reply'],
        ];
    }

    public function validate(array $data): array
    {
        if (($data['ok'] ?? null) !== true) {
            throw new AiMalformedOutputException(detail: '"ok" is not true.');
        }

        return ['ok' => true, 'reply' => Output::line($data['reply'] ?? null, 'reply', 50)];
    }
}
