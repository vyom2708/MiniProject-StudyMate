<?php

namespace App\Exceptions\Ai;

use RuntimeException;

/**
 * A generation request refused before any AI call: material not ready, a
 * generation already running, daily quota or cooldown, AI not configured.
 * The message is shown to the student as-is.
 */
class AiRequestRejected extends RuntimeException
{
    /**
     * @param  array<string, string>  $headers
     */
    public function __construct(
        string $message,
        public readonly int $status,
        public readonly string $errorCode,
        public readonly array $headers = [],
    ) {
        parent::__construct($message);
    }
}
