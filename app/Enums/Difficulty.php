<?php

namespace App\Enums;

/**
 * Difficulty of one question. A quiz as a whole uses QuizDifficulty.
 */
enum Difficulty: string
{
    case Easy = 'easy';
    case Medium = 'medium';
    case Hard = 'hard';

    public function label(): string
    {
        return ucfirst($this->value);
    }
}
