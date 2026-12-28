<?php

namespace App\Services\Materials;

/**
 * Normalised text of a material plus the numbers stored alongside it.
 */
final readonly class ExtractionResult
{
    public function __construct(
        public string $text,
        public ?int $pageCount,
        public int $wordCount,
        public int $charCount,
        public bool $truncated,
    ) {}
}
