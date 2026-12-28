<?php

namespace App\Models;

use App\Enums\AiGenerationStatus;
use App\Enums\QuizDifficulty;
use App\Models\Concerns\HasGenerationStatus;
use Database\Factories\QuizFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A multiple-choice quiz. Every generation creates a new row (attempts depend
 * on old ones); the row carries its own generation status.
 *
 * @property QuizDifficulty $difficulty
 * @property AiGenerationStatus $status
 */
#[Fillable(['material_id', 'topic_id', 'title', 'difficulty', 'question_count', 'requested_count'])]
class Quiz extends Model
{
    /** @use HasFactory<QuizFactory> */
    use HasFactory, HasGenerationStatus;

    /** @var array<string, mixed> */
    protected $attributes = [
        'status' => 'ready',
        'is_partial' => false,
    ];

    protected function casts(): array
    {
        return [
            'difficulty' => QuizDifficulty::class,
            'status' => AiGenerationStatus::class,
            'question_count' => 'integer',
            'requested_count' => 'integer',
            'input_chars' => 'integer',
            'source_chars' => 'integer',
            'is_partial' => 'boolean',
            'chunk_count' => 'integer',
            'request_count' => 'integer',
            'generated_at' => 'datetime',
            'started_at' => 'datetime',
            'finished_at' => 'datetime',
        ];
    }

    public function isReady(): bool
    {
        return $this->status === AiGenerationStatus::Ready;
    }

    public function requestedCount(): ?int
    {
        return $this->requested_count;
    }

    /**
     * Countdown for one attempt in seconds, or null when the timer is off.
     */
    public function timeLimitSeconds(): ?int
    {
        $perQuestion = (int) config('studymate.quiz.timer_seconds_per_question', 0);

        return $perQuestion > 0 && $this->question_count > 0 ? $perQuestion * $this->question_count : null;
    }

    /**
     * Adds attempts_count, best_score, best_percentage (submitted attempts only).
     *
     * @param  Builder<self>  $query
     */
    public function scopeWithAttemptStats(Builder $query): void
    {
        $submitted = fn ($q) => $q->whereNotNull('submitted_at');

        $query->withCount(['attempts' => $submitted])
            ->withMax(['attempts as best_score' => $submitted], 'score')
            ->withMax(['attempts as best_percentage' => $submitted], 'percentage');
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return BelongsTo<Material, $this> */
    public function material(): BelongsTo
    {
        return $this->belongsTo(Material::class);
    }

    /**
     * The topic the quiz was limited to (null = all topics of the material).
     *
     * @return BelongsTo<Topic, $this>
     */
    public function topic(): BelongsTo
    {
        return $this->belongsTo(Topic::class);
    }

    /** @return HasMany<Question, $this> */
    public function questions(): HasMany
    {
        return $this->hasMany(Question::class)->orderBy('position');
    }

    /** @return HasMany<QuizAttempt, $this> */
    public function attempts(): HasMany
    {
        return $this->hasMany(QuizAttempt::class);
    }
}
