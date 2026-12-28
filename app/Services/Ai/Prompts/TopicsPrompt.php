<?php

namespace App\Services\Ai\Prompts;

use App\Enums\AiFeature;

/**
 * Topic extraction (used when flashcards are generated before any summary).
 */
class TopicsPrompt extends Prompt
{
    public function __construct(
        private readonly string $title,
        private readonly string $subject,
        private readonly string $text,
        private readonly ?int $part = null,
        private readonly ?int $parts = null,
    ) {}

    public function feature(): AiFeature
    {
        return AiFeature::TopicExtraction;
    }

    public function system(): string
    {
        return PromptRules::system('You identify the topics a piece of study material covers, so a student can track progress per topic.');
    }

    public function user(): string
    {
        [$min, $max] = $this->range();

        return PromptRules::part($this->part, $this->parts)
            ."List the topics the material covers in \"topics\": {$min} to {$max} short, specific topic names (2 to 5 words, e.g. \"Light-dependent reactions\"), from broad to specific, without duplicates. Use fewer only if the material is very short.\n\n"
            .'The material is between the markers below.'."\n\n"
            .PromptRules::material($this->title, $this->subject, $this->text);
    }

    public function schema(): array
    {
        return [
            'type' => 'object',
            'properties' => [
                'topics' => [
                    'type' => 'array',
                    'items' => ['type' => 'string'],
                    'minItems' => 1,
                    'maxItems' => $this->range()[1],
                ],
            ],
            'required' => ['topics'],
        ];
    }

    public function validate(array $data): array
    {
        $max = $this->range()[1];

        $topics = Output::unique(array_map(
            fn ($t) => Output::line($t, 'topics[]', SummaryPrompt::MAX_TOPIC_CHARS),
            Output::list($data, 'topics', 1, $max + 2),
        ), fn (string $t) => $t);

        return ['topics' => array_slice($topics, 0, $max)];
    }

    /**
     * @return array{int, int}
     */
    private function range(): array
    {
        return $this->part !== null
            ? [1, 5]
            : [(int) config('studymate.ai.topics.min', 3), (int) config('studymate.ai.topics.max', 10)];
    }
}
