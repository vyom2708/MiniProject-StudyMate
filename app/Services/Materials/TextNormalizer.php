<?php

namespace App\Services\Materials;

/**
 * Turns raw extracted or pasted text into clean, valid UTF-8 that is safe to
 * store, count and later send to the AI: no null bytes or control characters,
 * consistent line endings, collapsed whitespace.
 */
class TextNormalizer
{
    public function normalize(string $text): string
    {
        $text = $this->toUtf8($text);

        // Null bytes and C0/C1 control characters, except tab and newline.
        $text = str_replace("\0", '', $text);
        $text = str_replace(["\r\n", "\r"], "\n", $text);
        $text = (string) preg_replace('/[\x{0001}-\x{0008}\x{000B}\x{000C}\x{000E}-\x{001F}\x{007F}-\x{009F}\x{FEFF}\x{FFFE}\x{FFFF}]/u', '', $text);

        // Any run of horizontal whitespace (tabs, NBSP, thin spaces...) becomes one space.
        $text = (string) preg_replace('/\h+/u', ' ', $text);
        $text = (string) preg_replace('/ ?\n ?/', "\n", $text);
        // At most one blank line between paragraphs.
        $text = (string) preg_replace("/\n{3,}/", "\n\n", $text);

        return trim($text);
    }

    /**
     * Cut to at most $maxChars characters, preferring a word boundary.
     *
     * @return array{0: string, 1: bool} [text, was truncated]
     */
    public function truncate(string $text, int $maxChars): array
    {
        if (mb_strlen($text) <= $maxChars) {
            return [$text, false];
        }

        $cut = mb_substr($text, 0, $maxChars);
        $lastSpace = max((int) mb_strrpos($cut, ' '), (int) mb_strrpos($cut, "\n"));

        // Only back off to the last space if that loses little text.
        if ($lastSpace > $maxChars - 200) {
            $cut = mb_substr($cut, 0, $lastSpace);
        }

        return [rtrim($cut), true];
    }

    public function wordCount(string $text): int
    {
        return (int) preg_match_all('/[\p{L}\p{M}\p{N}]+(?:[\'’\-][\p{L}\p{M}\p{N}]+)*/u', $text);
    }

    public function letterCount(string $text): int
    {
        return (int) preg_match_all('/\p{L}/u', $text);
    }

    private function toUtf8(string $text): string
    {
        // Byte-order marks decide the encoding when present (Windows Notepad).
        if (str_starts_with($text, "\xEF\xBB\xBF")) {
            $text = substr($text, 3);
        } elseif (str_starts_with($text, "\xFF\xFE")) {
            $text = mb_convert_encoding(substr($text, 2), 'UTF-8', 'UTF-16LE');
        } elseif (str_starts_with($text, "\xFE\xFF")) {
            $text = mb_convert_encoding(substr($text, 2), 'UTF-8', 'UTF-16BE');
        }

        if (! mb_check_encoding($text, 'UTF-8')) {
            // Most non-UTF-8 text files are Windows-1252; it maps every byte.
            $text = mb_convert_encoding($text, 'UTF-8', 'Windows-1252');
        }

        return mb_scrub($text, 'UTF-8');
    }
}
