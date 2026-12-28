<?php

namespace App\Exceptions\Ai;

use Throwable;

/**
 * The provider cannot be used right now: server errors after the retries,
 * network failure, rejected API key, unknown model, or AI not configured.
 */
class AiUnavailableException extends AiException
{
    public function __construct(
        private readonly string $reason = 'provider_unavailable',
        string $message = '',
        string $detail = '',
        ?Throwable $previous = null,
    ) {
        parent::__construct($message, $detail, $previous);
    }

    public static function notConfigured(string $detail): self
    {
        return new self('not_configured', 'AI features are not set up on this server yet.', $detail);
    }

    public static function authFailed(string $detail): self
    {
        return new self('provider_auth', 'The AI service is not available right now. Please try again later.', $detail);
    }

    public static function modelNotFound(string $detail): self
    {
        return new self('model_not_found', 'The AI service is not available right now. Please try again later.', $detail);
    }

    public static function badRequest(string $detail): self
    {
        return new self('provider_error', 'The AI service could not process this request. Please try again later.', $detail);
    }

    public function errorCode(): string
    {
        return $this->reason;
    }

    public function httpStatus(): int
    {
        return $this->reason === 'provider_error' ? 502 : 503;
    }

    protected function defaultMessage(): string
    {
        return 'The AI service is not available right now. Please try again later.';
    }
}
