<?php

namespace App\Exceptions\Ai;

/** The provider blocked the prompt or the answer (safety, blocklist, recitation...). */
class AiSafetyBlockedException extends AiException
{
    public function errorCode(): string
    {
        return 'safety_block';
    }

    public function httpStatus(): int
    {
        return 502;
    }

    protected function defaultMessage(): string
    {
        return 'The AI declined to process this material because of its content rules. Try a different material.';
    }

    public function consumedQuota(): bool
    {
        return true;
    }
}
