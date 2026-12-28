<?php

namespace App\Services\Ai;

/**
 * Validated output of one prompt run.
 */
final readonly class AiResult
{
    /**
     * @param  array<string, mixed>  $data  Normalised by Prompt::validate()
     * @param  int  $calls  Provider calls used (2 if the first answer was malformed)
     */
    public function __construct(
        public array $data,
        public string $provider,
        public string $model,
        public int $calls,
        public ?AiResponse $response = null,
    ) {}
}
