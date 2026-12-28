<?php

namespace App\Services\Ai\Prompts;

use App\Enums\AiFeature;

/**
 * Reduce step for long materials: combines the notes of every part
 * (SummaryPrompt in part mode) into one summary of the whole material.
 */
class SummaryCombinePrompt extends Prompt
{
    /**
     * @param  list<array{paragraphs: list<string>, key_points: list<string>, key_terms: list<array{term: string, definition: string}>, topics: list<string>}>  $notes
     */
    public function __construct(
        private readonly string $title,
        private readonly string $subject,
        private readonly array $notes,
    ) {}

    public function feature(): AiFeature
    {
        return AiFeature::Summary;
    }

    public function system(): string
    {
        return PromptRules::system('You combine revision notes on consecutive parts of one study material into a single faithful summary.');
    }

    public function user(): string
    {
        $maxTopics = (int) config('studymate.ai.topics.max', 10);
        $parts = count($this->notes);
        $notes = json_encode(
            array_map(fn (array $n, int $i) => ['part' => $i + 1] + $n, $this->notes, array_keys($this->notes)),
            JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT,
        );

        return <<<TEXT
        The notes below cover the {$parts} parts of one material, in order (as JSON). Combine them into one revision summary of the whole material, using only what the notes say:
        - summary_paragraphs: 2 to 4 short paragraphs (each under 120 words) that follow the order of the material.
        - key_points: 4 to 10 of the most important points, one sentence each, without repeats.
        - key_terms: up to 12 of the most important terms with one-sentence definitions taken from the notes, without repeats.
        - topics: 3 to {$maxTopics} short topic names (2 to 5 words) for the whole material, merging duplicates.

        TEXT
            .PromptRules::delimit('MATERIAL', "Title: {$this->title}\nSubject: {$this->subject}\n\nNotes:\n{$notes}");
    }

    public function schema(): array
    {
        return SummaryPrompt::summarySchema((int) config('studymate.ai.topics.max', 10));
    }

    public function validate(array $data): array
    {
        return SummaryPrompt::validateSummary($data, (int) config('studymate.ai.topics.max', 10));
    }
}
