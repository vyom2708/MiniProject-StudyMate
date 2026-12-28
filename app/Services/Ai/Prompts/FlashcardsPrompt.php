<?php

namespace App\Services\Ai\Prompts;

use App\Enums\AiFeature;
use App\Exceptions\Ai\AiMalformedOutputException;

/**
 * Question/answer flashcards, each tagged with one of the material's topics.
 */
class FlashcardsPrompt extends Prompt
{
    public const MAX_FRONT_CHARS = 300;

    public const MAX_BACK_CHARS = 800;

    /**
     * @param  list<string>  $topics  The material's topic names (allowed values for "topic")
     */
    public function __construct(
        private readonly string $title,
        private readonly string $subject,
        private readonly string $text,
        private readonly int $count,
        private readonly array $topics,
        private readonly ?int $part = null,
        private readonly ?int $parts = null,
    ) {}

    public function feature(): AiFeature
    {
        return AiFeature::Flashcards;
    }

    public function system(): string
    {
        return PromptRules::system('You write clear question-and-answer flashcards for active recall, based on the study material a student gives you.');
    }

    public function user(): string
    {
        $topics = json_encode($this->topics, JSON_UNESCAPED_UNICODE);

        return PromptRules::part($this->part, $this->parts)
            .<<<TEXT
            Create up to {$this->count} flashcards in "flashcards":
            - front: one clear question or prompt (under 25 words) that tests a single fact or idea.
            - back: the answer (under 60 words), stated as in the material.
            - topic: the topic the card belongs to, copied exactly from this list: {$topics}
            Cover the material evenly, do not test the same fact twice, and do not use yes/no questions. If the material is too short for {$this->count} distinct cards, create fewer cards rather than inventing content.

            The material is between the markers below.


            TEXT
            .PromptRules::material($this->title, $this->subject, $this->text);
    }

    public function schema(): array
    {
        $topic = ['type' => 'string'];
        if ($this->topics !== []) {
            $topic['enum'] = array_values($this->topics);
        }

        return [
            'type' => 'object',
            'properties' => [
                'flashcards' => [
                    'type' => 'array',
                    'items' => [
                        'type' => 'object',
                        'properties' => [
                            'front' => ['type' => 'string'],
                            'back' => ['type' => 'string'],
                            'topic' => $topic,
                        ],
                        'required' => ['front', 'back', 'topic'],
                    ],
                    'minItems' => 1,
                    'maxItems' => $this->count,
                ],
            ],
            'required' => ['flashcards'],
        ];
    }

    public function validate(array $data): array
    {
        // A few extra cards are trimmed; far more means the model ignored the request.
        $cards = Output::list($data, 'flashcards', 1, $this->count + 5);

        $byName = [];
        foreach ($this->topics as $name) {
            $byName[mb_strtolower($name)] = $name;
        }

        $cards = array_map(function ($card) use ($byName) {
            if (! is_array($card)) {
                throw new AiMalformedOutputException(detail: '"flashcards[]" is not an object.');
            }

            $topic = is_string($card['topic'] ?? null) ? mb_strtolower(trim($card['topic'])) : '';

            return [
                'front' => Output::text($card['front'] ?? null, 'flashcards[].front', self::MAX_FRONT_CHARS),
                'back' => Output::text($card['back'] ?? null, 'flashcards[].back', self::MAX_BACK_CHARS),
                // Unknown topic names are not fatal: the card is kept untagged.
                'topic' => $byName[$topic] ?? null,
            ];
        }, $cards);

        $cards = Output::unique($cards, fn (array $c) => $c['front']);

        return ['flashcards' => array_slice($cards, 0, $this->count)];
    }
}
