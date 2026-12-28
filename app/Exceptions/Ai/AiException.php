<?php

namespace App\Exceptions\Ai;

use RuntimeException;
use Throwable;

/**
 * Base class for every AI provider failure. getMessage() is written for the
 * student (shown as-is on the website and in the app); detail() is a short
 * technical reason for ai_usage_logs. Neither ever contains the API key or
 * the material text.
 */
abstract class AiException extends RuntimeException
{
    public function __construct(
        string $message = '',
        private readonly string $detail = '',
        ?Throwable $previous = null,
    ) {
        parent::__construct($message !== '' ? $message : $this->defaultMessage(), 0, $previous);
    }

    /** Stable machine-readable code (API `error_code`, logs). */
    abstract public function errorCode(): string;

    /** HTTP status for API responses: 502 (bad answer) or 503 (unavailable). */
    abstract public function httpStatus(): int;

    abstract protected function defaultMessage(): string;

    public function detail(): string
    {
        return mb_substr($this->detail !== '' ? $this->detail : $this->getMessage(), 0, 500);
    }

    /**
     * Whether the provider did real work (tokens were spent). Such calls count
     * towards the student's daily quota; outages and timeouts do not.
     */
    public function consumedQuota(): bool
    {
        return false;
    }
}
