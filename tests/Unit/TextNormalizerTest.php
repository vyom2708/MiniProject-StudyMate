<?php

namespace Tests\Unit;

use App\Services\Materials\TextNormalizer;
use PHPUnit\Framework\TestCase;

class TextNormalizerTest extends TestCase
{
    private TextNormalizer $normalizer;

    protected function setUp(): void
    {
        parent::setUp();

        $this->normalizer = new TextNormalizer;
    }

    public function test_strips_null_bytes_and_control_characters(): void
    {
        // Tabs are horizontal whitespace, so they collapse to one space.
        $this->assertSame("ab c\nd", $this->normalizer->normalize("a\0b\tc\x07\r\nd\x1B"));
    }

    public function test_collapses_whitespace_and_blank_lines(): void
    {
        $this->assertSame(
            "One two three\n\nFour",
            $this->normalizer->normalize("  One \t two\u{00A0}\u{2009}three  \n \n\n\n\n Four  "),
        );
    }

    public function test_output_is_always_valid_utf8(): void
    {
        // Windows-1252 "café – naïve"
        $this->assertSame('café – naïve', $this->normalizer->normalize("caf\xE9 \x96 na\xEFve"));
        // UTF-16LE with BOM (Windows Notepad "Unicode")
        $this->assertSame('Héllo', $this->normalizer->normalize("\xFF\xFE".mb_convert_encoding('Héllo', 'UTF-16LE', 'UTF-8')));
        // UTF-8 BOM removed
        $this->assertSame('Hi', $this->normalizer->normalize("\xEF\xBB\xBFHi"));
        // Valid UTF-8 untouched (Devanagari keeps its combining marks)
        $this->assertSame('प्रकाश संश्लेषण', $this->normalizer->normalize('प्रकाश संश्लेषण'));
    }

    public function test_truncates_at_a_word_boundary_and_flags_it(): void
    {
        [$text, $truncated] = $this->normalizer->truncate('alpha beta gamma delta', 13);

        $this->assertTrue($truncated);
        $this->assertSame('alpha beta', $text);

        $this->assertSame(['short', false], $this->normalizer->truncate('short', 100));
    }

    public function test_counts_words_in_any_script(): void
    {
        $this->assertSame(6, $this->normalizer->wordCount("It's a well-known fact: 42 cells."));
        $this->assertSame(2, $this->normalizer->wordCount('प्रकाश संश्लेषण'));
        $this->assertSame(0, $this->normalizer->wordCount(' ... '));
    }
}
