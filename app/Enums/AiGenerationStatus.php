<?php

namespace App\Enums;

enum AiGenerationStatus: string
{
    /** Queued, waiting for a worker (only with a real queue). */
    case Pending = 'pending';
    case Generating = 'generating';
    case Ready = 'ready';
    case Failed = 'failed';

    public function label(): string
    {
        return match ($this) {
            self::Pending => 'Queued',
            self::Generating => 'Generating',
            self::Ready => 'Ready',
            self::Failed => 'Failed',
        };
    }

    public function tone(): string
    {
        return match ($this) {
            self::Pending, self::Generating => 'info',
            self::Ready => 'success',
            self::Failed => 'error',
        };
    }

    public function isInProgress(): bool
    {
        return $this === self::Pending || $this === self::Generating;
    }
}
