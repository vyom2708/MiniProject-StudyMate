<?php

namespace App\Services\Ai;

/**
 * Splits text into chunks of at most $max characters, preferring paragraph,
 * then line, then sentence, then word boundaries.
 */
class TextChunker
{
    /**
     * @return list<string>
     */
    public function split(string $text, int $max): array
    {
        $text = trim($text);
        $max = max(1000, $max);

        if ($text === '') {
            return [];
        }

        $chunks = [];

        while (mb_strlen($text) > $max) {
            $window = mb_substr($text, 0, $max);
            $cut = $this->cutPosition($window);
            $chunks[] = trim(mb_substr($text, 0, $cut));
            $text = trim(mb_substr($text, $cut));
        }

        if ($text !== '') {
            $chunks[] = $text;
        }

        return array_values(array_filter($chunks, fn (string $chunk) => $chunk !== ''));
    }

    private function cutPosition(string $window): int
    {
        $length = mb_strlen($window);
        $minimum = (int) floor($length * 0.5); // never make tiny chunks

        foreach (["\n\n", "\n", '. ', '? ', '! ', ' '] as $separator) {
            $position = mb_strrpos($window, $separator);
            if ($position !== false && $position >= $minimum) {
                return $position + mb_strlen($separator);
            }
        }

        return $length;
    }
}
