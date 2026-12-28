<?php

namespace App\Services\Ai;

/**
 * Decoded JSON answer of the provider plus usage metadata.
 */
final readonly class AiResponse
{
    /**
     * @param  array<mixed>  $data  Decoded JSON (not yet validated)
     */
    public function __construct(
        public array $data,
        public string $model,
        public ?int $promptTokens = null,
        public ?int $completionTokens = null,
        public ?int $totalTokens = null,
        public ?string $finishReason = null,
    ) {}
}
