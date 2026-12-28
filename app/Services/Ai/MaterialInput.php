<?php

namespace App\Services\Ai;

use App\Models\Material;

/**
 * The part of a material that is sent to the AI: its extracted text cut at
 * AI_MAX_INPUT_CHARS and split into AI_CHUNK_CHARS chunks.
 */
final readonly class MaterialInput
{
    /**
     * @param  list<string>  $chunks
     */
    public function __construct(
        public array $chunks,
        public int $sourceChars,
        public int $inputChars,
        public bool $isPartial,
    ) {}

    public static function fromMaterial(Material $material, ?TextChunker $chunker = null): self
    {
        $text = trim((string) $material->extracted_text);
        $sourceChars = mb_strlen($text);
        $max = max(1000, (int) config('studymate.ai.max_input_chars', 100000));
        $isPartial = $sourceChars > $max;

        if ($isPartial) {
            $text = mb_substr($text, 0, $max);
        }

        $chunks = ($chunker ?? new TextChunker)->split($text, (int) config('studymate.ai.chunk_chars', 25000));

        return new self($chunks, $sourceChars, mb_strlen($text), $isPartial);
    }

    public function chunkCount(): int
    {
        return count($this->chunks);
    }

    public function isChunked(): bool
    {
        return count($this->chunks) > 1;
    }

    /**
     * Items (cards, questions) per chunk, proportional to chunk length (largest remainder), summing
     * to $count. A chunk can get 0 cards only if there are more chunks than items.
     *
     * @return list<int>
     */
    public function distribute(int $count): array
    {
        $lengths = array_map('mb_strlen', $this->chunks);
        $total = max(1, array_sum($lengths));

        $exact = array_map(fn (int $len) => $count * $len / $total, $lengths);
        $shares = array_map(fn (float $x) => (int) floor($x), $exact);

        $remainders = [];
        foreach ($exact as $i => $x) {
            $remainders[$i] = $x - $shares[$i];
        }
        arsort($remainders);

        $left = $count - array_sum($shares);
        foreach (array_keys($remainders) as $i) {
            if ($left <= 0) {
                break;
            }
            $shares[$i]++;
            $left--;
        }

        return $shares;
    }
}
