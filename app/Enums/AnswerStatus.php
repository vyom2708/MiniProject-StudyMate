<?php

namespace App\Enums;

/**
 * Outcome of one question in a submitted attempt. Skipped scores like
 * incorrect but is shown separately.
 */
enum AnswerStatus: string
{
    case Correct = 'correct';
    case Incorrect = 'incorrect';
    case Skipped = 'skipped';

    public function label(): string
    {
        return ucfirst($this->value);
    }

    public function tone(): string
    {
        return match ($this) {
            self::Correct => 'success',
            self::Incorrect => 'error',
            self::Skipped => 'neutral',
        };
    }

    public function icon(): string
    {
        return match ($this) {
            self::Correct => 'circle-check',
            self::Incorrect => 'circle-x',
            self::Skipped => 'circle-minus',
        };
    }
}
