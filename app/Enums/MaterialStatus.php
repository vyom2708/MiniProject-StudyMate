<?php

namespace App\Enums;

/**
 * Lifecycle of an uploaded study material:
 * uploaded -> processing -> ready | failed.
 */
enum MaterialStatus: string
{
    case Uploaded = 'uploaded';
    case Processing = 'processing';
    case Ready = 'ready';
    case Failed = 'failed';

    public function label(): string
    {
        return match ($this) {
            self::Uploaded => 'Queued',
            self::Processing => 'Processing',
            self::Ready => 'Ready',
            self::Failed => 'Failed',
        };
    }

    /**
     * Badge tone in the design system (docs/DESIGN.md).
     */
    public function tone(): string
    {
        return match ($this) {
            self::Uploaded, self::Processing => 'info',
            self::Ready => 'success',
            self::Failed => 'error',
        };
    }

    /**
     * Still waiting for text extraction to finish.
     */
    public function isPending(): bool
    {
        return $this === self::Uploaded || $this === self::Processing;
    }
}
