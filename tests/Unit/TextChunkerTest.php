<?php

namespace Tests\Unit;

use App\Services\Ai\TextChunker;
use PHPUnit\Framework\TestCase;

class TextChunkerTest extends TestCase
{
    public function test_short_text_is_one_chunk(): void
    {
        $this->assertSame(['Hello world.'], (new TextChunker)->split('  Hello world.  ', 5000));
        $this->assertSame([], (new TextChunker)->split('   ', 5000));
    }

    public function test_splits_on_paragraph_boundaries_within_the_limit(): void
    {
        $paragraph = str_repeat('word ', 150).'end.'; // ~754 chars
        $text = implode("\n\n", array_fill(0, 6, $paragraph));

        $chunks = (new TextChunker)->split($text, 2000);

        $this->assertGreaterThan(1, count($chunks));
        foreach ($chunks as $chunk) {
            $this->assertLessThanOrEqual(2000, mb_strlen($chunk));
            $this->assertStringEndsWith('end.', $chunk); // cut between paragraphs
        }
        $this->assertSame(
            preg_replace('/\s+/', ' ', $text),
            preg_replace('/\s+/', ' ', implode(' ', $chunks)),
        );
    }

    public function test_hard_splits_text_without_any_separator(): void
    {
        $chunks = (new TextChunker)->split(str_repeat('é', 2500), 1000);

        $this->assertSame([1000, 1000, 500], array_map('mb_strlen', $chunks));
    }
}
