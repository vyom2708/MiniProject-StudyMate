<?php

namespace App\Services\Ai\Prompts;

use App\Enums\AiFeature;
use App\Exceptions\Ai\AiMalformedOutputException;

/**
 * Summary + key points + key terms + topics for a whole (short) material, or
 * notes for one part of a long material (map step; see SummaryCombinePrompt).
 */
class SummaryPrompt extends Prompt
{
    /** Hard limits enforced on the answer (the prompt asks for less). */
    public const MAX_PARAGRAPHS = 6;

    public const MAX_PARAGRAPH_CHARS = 2500;

    public const MAX_POINTS = 12;

    public const MAX_POINT_CHARS = 400;

    public const MAX_TERMS = 15;

    public const MAX_TERM_CHARS = 120;

    public const MAX_DEFINITION_CHARS = 600;

    public const MAX_TOPIC_CHARS = 100;

    public function __construct(
        private readonly string $title,
        private readonly string $subject,
        private readonly string $text,
        private readonly ?int $part = null,
        private readonly ?int $parts = null,
    ) {}

    public function feature(): AiFeature
    {
        return AiFeature::Summary;
    }

    public function system(): string
    {
        return PromptRules::system('You write faithful revision summaries of the study material a student gives you.');
    }

    public function user(): string
    {
        $maxTopics = (int) config('studymate.ai.topics.max', 10);
        $isPart = $this->part !== null;

        $instructions = $isPart
            ? <<<'TEXT'
            Write revision notes for this part of the material:
            - summary_paragraphs: 1 or 2 short paragraphs (each under 120 words) with the main ideas of this part.
            - key_points: 2 to 6 key points, one sentence each.
            - key_terms: up to 8 important terms that this part defines or explains, each with a one-sentence definition based on the text. Use an empty list if there are none.
            - topics: 1 to 5 short topic names (2 to 5 words) covered in this part.
            TEXT
            : <<<TEXT
            Write a revision summary of the material:
            - summary_paragraphs: 1 to 3 short paragraphs (each under 120 words) that cover the main ideas in the order of the material.
            - key_points: 3 to 8 key points, one sentence each. Use fewer if the material is short; never invent points.
            - key_terms: up to 10 important terms that the material defines or explains, each with a one-sentence definition based on the text. Use an empty list if there are none.
            - topics: 3 to {$maxTopics} short topic names (2 to 5 words, e.g. "Light-dependent reactions") that the material covers, from broad to specific. Use fewer only if the material is very short.
            TEXT;

        return PromptRules::part($this->part, $this->parts)
            .$instructions
            ."\n\nThe material is between the markers below.\n\n"
            .PromptRules::material($this->title, $this->subject, $this->text);
    }

    public function schema(): array
    {
        return self::summarySchema((int) config('studymate.ai.topics.max', 10));
    }

    /**
     * @return array<string, mixed>
     */
    public static function summarySchema(int $maxTopics): array
    {
        return [
            'type' => 'object',
            'properties' => [
                'summary_paragraphs' => [
                    'type' => 'array',
                    'description' => 'Short summary, one string per paragraph.',
                    'items' => ['type' => 'string'],
                    'minItems' => 1,
                    'maxItems' => 4,
                ],
                'key_points' => [
                    'type' => 'array',
                    'items' => ['type' => 'string'],
                    'minItems' => 1,
                    'maxItems' => 10,
                ],
                'key_terms' => [
                    'type' => 'array',
                    'items' => [
                        'type' => 'object',
                        'properties' => [
                            'term' => ['type' => 'string'],
                            'definition' => ['type' => 'string'],
                        ],
                        'required' => ['term', 'definition'],
                    ],
                    'maxItems' => 12,
                ],
                'topics' => [
                    'type' => 'array',
                    'items' => ['type' => 'string'],
                    'minItems' => 1,
                    'maxItems' => $maxTopics,
                ],
            ],
            'required' => ['summary_paragraphs', 'key_points', 'key_terms', 'topics'],
        ];
    }

    public function validate(array $data): array
    {
        return self::validateSummary($data, (int) config('studymate.ai.topics.max', 10));
    }

    /**
     * @param  array<mixed>  $data
     * @return array{paragraphs: list<string>, key_points: list<string>, key_terms: list<array{term: string, definition: string}>, topics: list<string>}
     */
    public static function validateSummary(array $data, int $maxTopics): array
    {
        $paragraphs = array_map(
            fn ($p) => Output::text($p, 'summary_paragraphs[]', self::MAX_PARAGRAPH_CHARS),
            Output::list($data, 'summary_paragraphs', 1, self::MAX_PARAGRAPHS),
        );

        $points = Output::unique(array_map(
            fn ($p) => Output::line($p, 'key_points[]', self::MAX_POINT_CHARS),
            Output::list($data, 'key_points', 1, self::MAX_POINTS),
        ), fn (string $p) => $p);

        $terms = Output::unique(array_map(function ($t) {
            if (! is_array($t)) {
                throw new AiMalformedOutputException(detail: '"key_terms[]" is not an object.');
            }

            return [
                'term' => Output::line($t['term'] ?? null, 'key_terms[].term', self::MAX_TERM_CHARS),
                'definition' => Output::line($t['definition'] ?? null, 'key_terms[].definition', self::MAX_DEFINITION_CHARS),
            ];
        }, Output::list($data, 'key_terms', 0, self::MAX_TERMS)), fn (array $t) => $t['term']);

        $topics = Output::unique(array_map(
            fn ($t) => Output::line($t, 'topics[]', self::MAX_TOPIC_CHARS),
            Output::list($data, 'topics', 1, $maxTopics + 2),
        ), fn (string $t) => $t);

        return [
            'paragraphs' => $paragraphs,
            'key_points' => $points,
            'key_terms' => $terms,
            'topics' => array_slice($topics, 0, $maxTopics),
        ];
    }
}
