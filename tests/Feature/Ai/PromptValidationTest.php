<?php

namespace Tests\Feature\Ai;

use App\Exceptions\Ai\AiMalformedOutputException;
use App\Services\Ai\Prompts\FlashcardsPrompt;
use App\Services\Ai\Prompts\SummaryPrompt;
use App\Services\Ai\Prompts\TopicsPrompt;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * The decoded AI JSON is the real contract: types, counts and lengths are
 * checked in code (the provider does not enforce lengths).
 */
class PromptValidationTest extends TestCase
{
    private function summary(): SummaryPrompt
    {
        return new SummaryPrompt('Title', 'Subject', 'Some text');
    }

    private function valid(): array
    {
        return [
            'summary_paragraphs' => ['  First   paragraph.  ', 'Second.'],
            'key_points' => ['Point A', 'point a', 'Point B'],
            'key_terms' => [['term' => ' Osmosis ', 'definition' => 'Water moving across a membrane.']],
            'topics' => ['Topic 1', 'Topic 2', 'Topic 3'],
        ];
    }

    public function test_valid_summary_is_normalised(): void
    {
        $out = $this->summary()->validate($this->valid());

        $this->assertSame(['First paragraph.', 'Second.'], $out['paragraphs']);
        $this->assertSame(['Point A', 'Point B'], $out['key_points']); // case-insensitive duplicate removed
        $this->assertSame('Osmosis', $out['key_terms'][0]['term']);
    }

    /**
     * @return array<string, array{callable(array): array}>
     */
    public static function brokenSummaries(): array
    {
        return [
            'missing field' => [fn (array $d) => array_diff_key($d, ['key_points' => 1])],
            'wrong type' => [fn (array $d) => ['summary_paragraphs' => 'a string'] + $d],
            'empty list' => [fn (array $d) => ['summary_paragraphs' => []] + $d],
            'empty string' => [fn (array $d) => ['key_points' => ['  ']] + $d],
            'too long' => [fn (array $d) => ['key_points' => [str_repeat('x', 401)]] + $d],
            'too many' => [fn (array $d) => ['key_points' => array_fill(0, 13, 'p')] + $d],
            'term not object' => [fn (array $d) => ['key_terms' => ['Osmosis']] + $d],
            'missing definition' => [fn (array $d) => ['key_terms' => [['term' => 'Osmosis']]] + $d],
            'not a list' => [fn (array $d) => ['topics' => ['a' => 'Topic']] + $d],
        ];
    }

    #[DataProvider('brokenSummaries')]
    public function test_broken_summaries_are_rejected(callable $break): void
    {
        $this->expectException(AiMalformedOutputException::class);
        $this->summary()->validate($break($this->valid()));
    }

    public function test_flashcards_validation(): void
    {
        $prompt = new FlashcardsPrompt('T', 'S', 'text', 5, ['Cells']);

        $out = $prompt->validate(['flashcards' => [
            ['front' => 'Q1?', 'back' => 'A1', 'topic' => 'cells'],
            ['front' => 'q1?', 'back' => 'duplicate', 'topic' => 'Cells'],
            ['front' => 'Q2?', 'back' => 'A2', 'topic' => 'Unknown'],
        ]]);

        $this->assertCount(2, $out['flashcards']);
        $this->assertSame('Cells', $out['flashcards'][0]['topic']);
        $this->assertNull($out['flashcards'][1]['topic']);

        $this->expectException(AiMalformedOutputException::class);
        $prompt->validate(['flashcards' => [['front' => 'Q', 'back' => str_repeat('x', 801), 'topic' => 'Cells']]]);
    }

    public function test_far_too_many_flashcards_are_rejected(): void
    {
        $this->expectException(AiMalformedOutputException::class);
        (new FlashcardsPrompt('T', 'S', 'text', 5, []))->validate(['flashcards' => array_fill(0, 11, ['front' => 'Q', 'back' => 'A', 'topic' => 'x'])]);
    }

    public function test_topics_are_capped_and_deduplicated(): void
    {
        $out = (new TopicsPrompt('T', 'S', 'text'))->validate(['topics' => ['A', 'a', 'B', 'C', 'D', 'E', 'F', 'G', 'H', 'I', 'J', 'K']]);

        $this->assertCount(10, $out['topics']);
        $this->assertSame('A', $out['topics'][0]);
        $this->assertSame('B', $out['topics'][1]);
    }
}
