<?php

namespace App\Models;

use Database\Factories\QuizAttemptFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * One run through a quiz. The score is always computed by the server
 * (AttemptService); correct answers and explanations may only be shown once
 * isSubmitted() is true.
 */
#[Fillable(['quiz_id', 'score', 'total', 'percentage', 'time_spent_seconds', 'started_at', 'submitted_at', 'client_uuid'])]
class QuizAttempt extends Model
{
    /** @use HasFactory<QuizAttemptFactory> */
    use HasFactory;

    protected function casts(): array
    {
        return [
            'score' => 'integer',
            'total' => 'integer',
            'percentage' => 'float',
            'time_spent_seconds' => 'integer',
            'started_at' => 'datetime',
            'submitted_at' => 'datetime',
        ];
    }

    public function isSubmitted(): bool
    {
        return $this->submitted_at !== null;
    }

    /**
     * "4 min 12 s", or null if the client sent no duration.
     */
    public function durationLabel(): ?string
    {
        if ($this->time_spent_seconds === null) {
            return null;
        }

        $seconds = $this->time_spent_seconds;
        $hours = intdiv($seconds, 3600);
        $minutes = intdiv($seconds % 3600, 60);
        $rest = $seconds % 60;

        return match (true) {
            $hours > 0 => "{$hours} h {$minutes} min",
            $minutes > 0 => $rest > 0 ? "{$minutes} min {$rest} s" : "{$minutes} min",
            default => "{$rest} s",
        };
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return BelongsTo<Quiz, $this> */
    public function quiz(): BelongsTo
    {
        return $this->belongsTo(Quiz::class);
    }

    /** @return HasMany<AttemptAnswer, $this> */
    public function answers(): HasMany
    {
        return $this->hasMany(AttemptAnswer::class);
    }
}
