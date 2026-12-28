<?php

namespace App\Models;

use App\Enums\AnswerStatus;
use Database\Factories\AttemptAnswerFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['question_id', 'selected_index', 'is_correct', 'time_taken_seconds'])]
class AttemptAnswer extends Model
{
    /** @use HasFactory<AttemptAnswerFactory> */
    use HasFactory;

    protected function casts(): array
    {
        return [
            'selected_index' => 'integer',
            'is_correct' => 'boolean',
            'time_taken_seconds' => 'integer',
        ];
    }

    public function status(): AnswerStatus
    {
        return match (true) {
            $this->selected_index === null => AnswerStatus::Skipped,
            $this->is_correct => AnswerStatus::Correct,
            default => AnswerStatus::Incorrect,
        };
    }

    /** @return BelongsTo<QuizAttempt, $this> */
    public function attempt(): BelongsTo
    {
        return $this->belongsTo(QuizAttempt::class, 'quiz_attempt_id');
    }

    /** @return BelongsTo<Question, $this> */
    public function question(): BelongsTo
    {
        return $this->belongsTo(Question::class);
    }
}
