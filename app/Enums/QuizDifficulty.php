<?php

namespace App\Enums;

/**
 * Difficulty chosen for a whole quiz. "mixed" asks for a spread; every
 * question still has its own Difficulty (easy, medium or hard).
 */
enum QuizDifficulty: string
{
    case Easy = 'easy';
    case Medium = 'medium';
    case Hard = 'hard';
    case Mixed = 'mixed';

    public function label(): string
    {
        return ucfirst($this->value);
    }

    /**
     * Difficulties a question of this quiz may have.
     *
     * @return list<string>
     */
    public function questionValues(): array
    {
        return $this === self::Mixed
            ? array_column(Difficulty::cases(), 'value')
            : [$this->value];
    }

    /**
     * value => label, for selects.
     *
     * @return array<string, string>
     */
    public static function options(): array
    {
        return collect(self::cases())->mapWithKeys(fn (self $d) => [$d->value => $d->label()])->all();
    }
}
