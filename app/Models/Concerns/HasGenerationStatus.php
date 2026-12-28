<?php

namespace App\Models\Concerns;

use App\Enums\AiGenerationStatus;

/**
 * Status of an AI generation stored on the model (status, error_code,
 * error_message, updated_at): pending -> generating -> ready | failed.
 *
 * @property AiGenerationStatus $status
 */
trait HasGenerationStatus
{
    /**
     * Still pending/generating long after it should have finished: the worker
     * died or the request was killed. It may be started again.
     */
    public function isStale(): bool
    {
        return $this->status->isInProgress()
            && $this->updated_at !== null
            && $this->updated_at->lt(now()->subMinutes((int) config('studymate.ai.stale_after_minutes', 15)));
    }

    public function isInProgress(): bool
    {
        return $this->status->isInProgress() && ! $this->isStale();
    }

    /**
     * Status as clients should see it (a stale run is reported as failed).
     */
    public function currentStatus(): AiGenerationStatus
    {
        return $this->isStale() ? AiGenerationStatus::Failed : $this->status;
    }

    public function currentErrorCode(): ?string
    {
        return $this->isStale() ? 'interrupted' : $this->error_code;
    }

    public function currentErrorMessage(): ?string
    {
        return $this->isStale()
            ? 'Generation was interrupted before it finished. Please try again.'
            : $this->error_message;
    }
}
