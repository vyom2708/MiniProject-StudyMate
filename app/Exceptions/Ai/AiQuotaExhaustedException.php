<?php

namespace App\Exceptions\Ai;

/**
 * The provider refused because the API key's own quota or rate limit is used
 * up (HTTP 429 RESOURCE_EXHAUSTED after the retries). Not the student's quota.
 */
class AiQuotaExhaustedException extends AiException
{
    public function errorCode(): string
    {
        return 'provider_quota';
    }

    public function httpStatus(): int
    {
        return 503;
    }

    protected function defaultMessage(): string
    {
        return 'The AI service is busy or has reached its usage limit. Please try again later.';
    }
}
