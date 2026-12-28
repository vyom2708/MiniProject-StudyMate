<?php

namespace App\Exceptions\Ai;

/**
 * The provider answered, but not with JSON that matches what we asked for
 * (invalid JSON, missing fields, wrong counts, cut off at the token limit).
 */
class AiMalformedOutputException extends AiException
{
    public function errorCode(): string
    {
        return 'malformed_output';
    }

    public function httpStatus(): int
    {
        return 502;
    }

    protected function defaultMessage(): string
    {
        return 'The AI returned an answer we could not use. Please try again.';
    }

    public function consumedQuota(): bool
    {
        return true;
    }
}
