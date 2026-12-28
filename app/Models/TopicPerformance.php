<?php

namespace App\Models;

use App\Enums\MasteryLevel;
use Database\Factories\TopicPerformanceFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Aggregated accuracy of one student on one topic. Accuracy values are
 * percentages (0-100).
 *
 * `level` stays null until the adaptive engine (Milestone 5) sets it.
 *
 * @property ?MasteryLevel $level
 */
#[Table('topic_performance')]
#[Fillable(['topic_id', 'attempted', 'correct', 'recent_accuracy', 'overall_accuracy', 'level', 'last_attempted_at'])]
class TopicPerformance extends Model
{
    /** @use HasFactory<TopicPerformanceFactory> */
    use HasFactory;

    protected function casts(): array
    {
        return [
            'attempted' => 'integer',
            'correct' => 'integer',
            'recent_accuracy' => 'decimal:2',
            'overall_accuracy' => 'decimal:2',
            'level' => MasteryLevel::class,
            'last_attempted_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return BelongsTo<Topic, $this> */
    public function topic(): BelongsTo
    {
        return $this->belongsTo(Topic::class);
    }
}
