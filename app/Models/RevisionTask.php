<?php

namespace App\Models;

use App\Enums\RevisionTaskStatus;
use Database\Factories\RevisionTaskFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property RevisionTaskStatus $status
 */
#[Fillable(['topic_id', 'due_date', 'status', 'reason', 'completed_at'])]
class RevisionTask extends Model
{
    /** @use HasFactory<RevisionTaskFactory> */
    use HasFactory;

    /** @var array<string, mixed> */
    protected $attributes = [
        'status' => 'pending',
    ];

    protected function casts(): array
    {
        return [
            'due_date' => 'date',
            'status' => RevisionTaskStatus::class,
            'completed_at' => 'datetime',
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
