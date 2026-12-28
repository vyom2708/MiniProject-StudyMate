<?php

namespace App\Models;

use App\Enums\Difficulty;
use Database\Factories\QuestionFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * SECURITY: `correct_index` and `explanation` must never be sent to a client
 * before the attempt is submitted. Always expose questions through an API
 * Resource that omits them, never by serialising the model directly.
 *
 * @property Difficulty $difficulty
 */
#[Fillable(['topic_id', 'position', 'text', 'options', 'correct_index', 'explanation', 'difficulty'])]
class Question extends Model
{
    /** @use HasFactory<QuestionFactory> */
    use HasFactory;

    protected function casts(): array
    {
        return [
            'options' => 'array',
            'correct_index' => 'integer',
            'position' => 'integer',
            'difficulty' => Difficulty::class,
        ];
    }

    public function isCorrect(?int $selectedIndex): bool
    {
        return $selectedIndex !== null && $selectedIndex === $this->correct_index;
    }

    /** @return BelongsTo<Quiz, $this> */
    public function quiz(): BelongsTo
    {
        return $this->belongsTo(Quiz::class);
    }

    /** @return BelongsTo<Topic, $this> */
    public function topic(): BelongsTo
    {
        return $this->belongsTo(Topic::class);
    }

    /** @return HasMany<AttemptAnswer, $this> */
    public function answers(): HasMany
    {
        return $this->hasMany(AttemptAnswer::class);
    }
}
