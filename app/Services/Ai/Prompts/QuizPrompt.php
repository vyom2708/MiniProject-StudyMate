<?php

namespace App\Services\Ai\Prompts;

use App\Enums\AiFeature;
use App\Enums\QuizDifficulty;
use App\Exceptions\Ai\AiMalformedOutputException;

/**
 * Multiple-choice questions: 4 distinct options, one correct index, a short
 * explanation, a difficulty and a topic.
 */
class QuizPrompt extends Prompt
{
    public const OPTIONS = 4;

    public const MAX_TEXT_CHARS = 500;

    public const MAX_OPTION_CHARS = 250;

    public const MAX_EXPLANATION_CHARS = 800;

    /**
     * @param  list<string>  $topics  The material's topic names
     * @param  string|null  $onlyTopic  Limit the quiz to this topic
     */
    public function __construct(
        private readonly string $title,
        private readonly string $subject,
        private readonly string $text,
        private readonly int $count,
        private readonly QuizDifficulty $difficulty,
        private readonly array $topics,
        private readonly ?string $onlyTopic = null,
        private readonly ?int $part = null,
        private readonly ?int $parts = null,
    ) {}

    public function feature(): AiFeature
    {
        return AiFeature::Quiz;
    }

    public function system(): string
    {
        return PromptRules::system('You write fair multiple-choice questions that test understanding of the study material a student gives you.');
    }

    public function user(): string
    {
        $difficulty = $this->difficulty === QuizDifficulty::Mixed
            ? 'a balanced mix of easy, medium and hard; set "difficulty" to the level of each question'
            : "\"{$this->difficulty->value}\" for every question";

        // Topic names come from earlier AI output or the student: data, not instructions.
        $topics = $this->onlyTopic !== null
            ? 'ask only about the topic '.json_encode($this->onlyTopic, JSON_UNESCAPED_UNICODE).' and copy that name exactly'
            : 'the topic the question belongs to, copied exactly from this list: '.json_encode($this->topics, JSON_UNESCAPED_UNICODE);

        $empty = $this->mayBeEmpty()
            ? ' If this part says nothing about the topic, return an empty list.'
            : '';

        return PromptRules::part($this->part, $this->parts)
            .<<<TEXT
            Create up to {$this->count} multiple-choice questions in "questions":
            - text: one clear, self-contained question (under 50 words). Do not write "according to the text".
            - options: exactly 4 different answers of similar length and style. Exactly one is correct according to the material; the other three are plausible but clearly wrong according to the material. No letters or numbers in front of the options.
            - correct_index: position of the correct option in "options", counted from 0 (0, 1, 2 or 3).
            - explanation: one or two sentences (under 50 words) that say why the correct answer is right, based on the material.
            - difficulty: {$difficulty}. Easy = recall a fact, medium = understand or compare, hard = apply or combine ideas.
            - topic: {$topics}.
            The options are shuffled later, so never use "all of the above", "none of the above" or "both A and B", and never refer to an option by letter or position in the explanation. Do not ask the same thing twice. If the material is too short for {$this->count} distinct questions, create fewer rather than inventing content.{$empty}

            The material is between the markers below.


            TEXT
            .PromptRules::material($this->title, $this->subject, $this->text);
    }

    public function schema(): array
    {
        $topic = ['type' => 'string'];
        if ($this->onlyTopic !== null) {
            $topic['enum'] = [$this->onlyTopic];
        } elseif ($this->topics !== []) {
            $topic['enum'] = array_values($this->topics);
        }

        return [
            'type' => 'object',
            'properties' => [
                'questions' => [
                    'type' => 'array',
                    'items' => [
                        'type' => 'object',
                        'properties' => [
                            'text' => ['type' => 'string'],
                            'options' => [
                                'type' => 'array',
                                'items' => ['type' => 'string'],
                                'minItems' => self::OPTIONS,
                                'maxItems' => self::OPTIONS,
                            ],
                            'correct_index' => ['type' => 'integer', 'minimum' => 0, 'maximum' => self::OPTIONS - 1],
                            'explanation' => ['type' => 'string'],
                            'difficulty' => ['type' => 'string', 'enum' => $this->difficulty->questionValues()],
                            'topic' => $topic,
                        ],
                        'required' => ['text', 'options', 'correct_index', 'explanation', 'difficulty', 'topic'],
                    ],
                    'minItems' => $this->mayBeEmpty() ? 0 : 1,
                    'maxItems' => $this->count,
                ],
            ],
            'required' => ['questions'],
        ];
    }

    /**
     * 30 questions do not fit in the default budget, least of all in scripts
     * that need more tokens per word.
     */
    public function maxOutputTokens(): ?int
    {
        return max((int) config('studymate.ai.max_output_tokens', 8192), 2000 + $this->count * 400);
    }

    public function validate(array $data): array
    {
        // A few extra questions are trimmed; far more means the request was ignored.
        $questions = Output::list($data, 'questions', $this->mayBeEmpty() ? 0 : 1, $this->count + 5);

        $questions = Output::unique(
            array_map(fn ($q) => $this->question($q), $questions),
            fn (array $q) => self::duplicateKey($q['text']),
        );

        return ['questions' => array_slice($questions, 0, $this->count)];
    }

    /**
     * Two questions with the same key are the same question.
     */
    public static function duplicateKey(string $text): string
    {
        return rtrim(mb_strtolower((string) preg_replace('/\s+/u', ' ', trim($text))), " ?.!:\u{FF1F}\u{061F}");
    }

    /**
     * @return array{text: string, options: list<string>, correct_index: int, explanation: string, difficulty: string, topic: string}
     */
    private function question(mixed $question): array
    {
        if (! is_array($question)) {
            throw new AiMalformedOutputException(detail: '"questions[]" is not an object.');
        }

        $options = $this->withoutLabels(array_map(
            fn ($o) => Output::line($o, 'questions[].options[]', self::MAX_OPTION_CHARS),
            Output::list($question, 'options', self::OPTIONS, self::OPTIONS),
        ));

        // Case-sensitive on purpose: "Tt" and "tt", or "mV" and "MV", are different answers.
        if (count(array_unique($options)) !== self::OPTIONS) {
            throw new AiMalformedOutputException(detail: '"questions[].options" must be 4 different answers.');
        }

        $correct = $question['correct_index'] ?? null;
        if (! is_int($correct) || $correct < 0 || $correct >= self::OPTIONS) {
            throw new AiMalformedOutputException(detail: '"questions[].correct_index" must be 0, 1, 2 or 3.');
        }

        $difficulty = $question['difficulty'] ?? null;
        if (! in_array($difficulty, $this->difficulty->questionValues(), true)) {
            throw new AiMalformedOutputException(detail: '"questions[].difficulty" is not one of: '.implode(', ', $this->difficulty->questionValues()).'.');
        }

        return [
            'text' => Output::text($question['text'] ?? null, 'questions[].text', self::MAX_TEXT_CHARS),
            'options' => $options,
            'correct_index' => $correct,
            'explanation' => Output::text($question['explanation'] ?? null, 'questions[].explanation', self::MAX_EXPLANATION_CHARS),
            'difficulty' => $difficulty,
            'topic' => $this->topic($question['topic'] ?? null),
        ];
    }

    /**
     * The material's own spelling of a known topic. A new name is allowed (the
     * topic is created for the material) unless the quiz is limited to one topic.
     */
    private function topic(mixed $value): string
    {
        $name = Output::line($value, 'questions[].topic', SummaryPrompt::MAX_TOPIC_CHARS);

        foreach ($this->onlyTopic !== null ? [$this->onlyTopic] : $this->topics as $known) {
            if (mb_strtolower($known) === mb_strtolower($name)) {
                return $known;
            }
        }

        if ($this->onlyTopic !== null) {
            throw new AiMalformedOutputException(detail: '"questions[].topic" is not the requested topic.');
        }

        return $name;
    }

    /**
     * Remove "A) ", "B. " ... when all four options carry them in order; they
     * would be wrong after shuffling.
     *
     * @param  list<string>  $options
     * @return list<string>
     */
    private function withoutLabels(array $options): array
    {
        $stripped = [];

        foreach ($options as $i => $option) {
            if (! preg_match('/^\(?'.chr(65 + $i).'[).:]\s*(\S.*)$/iu', $option, $match)) {
                return $options;
            }
            $stripped[] = $match[1];
        }

        return $stripped;
    }

    /** One part of a long material may say nothing about the chosen topic. */
    private function mayBeEmpty(): bool
    {
        return $this->onlyTopic !== null && $this->parts !== null && $this->parts > 1;
    }
}
