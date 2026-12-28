<?php

namespace App\Services\Ai\Contracts;

use App\Exceptions\Ai\AiException;
use App\Services\Ai\AiRequest;
use App\Services\Ai\AiResponse;

/**
 * A large language model that can answer with JSON matching a schema.
 * Bound in AppServiceProvider from config('studymate.ai.provider').
 * Implementations must never log or expose the API key.
 */
interface AiProvider
{
    /** Short provider id stored with every result, e.g. "gemini". */
    public function name(): string;

    /** The configured model id, or null if none is set. */
    public function model(): ?string;

    /** Key and model are set. */
    public function isConfigured(): bool;

    /**
     * One structured-output request. Retries transient provider errors
     * itself; returns the decoded JSON (not yet validated against the prompt).
     *
     * @throws AiException
     */
    public function generateJson(AiRequest $request): AiResponse;
}
