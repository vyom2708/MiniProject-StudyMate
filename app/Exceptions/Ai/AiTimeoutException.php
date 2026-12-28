<?php

namespace App\Exceptions\Ai;

/** The provider did not answer within AI_TIMEOUT seconds. */
class AiTimeoutException extends AiException
{
    public function errorCode(): string
    {
        return 'timeout';
    }

    public function httpStatus(): int
    {
        return 503;
    }

    protected function defaultMessage(): string
    {
        return 'The AI took too long to answer. Please try again in a moment.';
    }
}
