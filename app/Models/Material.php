<?php

namespace App\Models;

use App\Enums\MaterialSource;
use App\Enums\MaterialStatus;
use Database\Factories\MaterialFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Str;

/**
 * A study material (PDF, text file or pasted text) owned by a student.
 *
 * `file_path` is a path on the private "local" disk
 * (materials/{user_id}/{random}.{ext}) and is never sent to a client.
 *
 * @property MaterialStatus $status
 * @property MaterialSource $source
 */
#[Fillable(['title', 'subject', 'source', 'file_path', 'original_name', 'mime', 'size', 'extracted_text', 'page_count', 'word_count', 'char_count', 'is_truncated', 'status', 'error_message', 'processed_at'])]
#[Hidden(['extracted_text', 'file_path'])]
class Material extends Model
{
    /** @use HasFactory<MaterialFactory> */
    use HasFactory;

    /**
     * Columns for list views: everything except the (large) extracted text.
     */
    public const LIST_COLUMNS = [
        'id', 'user_id', 'title', 'subject', 'source', 'file_path', 'original_name', 'mime', 'size',
        'page_count', 'word_count', 'char_count', 'is_truncated', 'status', 'error_message',
        'processed_at', 'created_at', 'updated_at',
    ];

    /** @var array<string, mixed> */
    protected $attributes = [
        'status' => 'uploaded',
        'source' => 'pdf',
        'is_truncated' => false,
    ];

    protected function casts(): array
    {
        return [
            'status' => MaterialStatus::class,
            'source' => MaterialSource::class,
            'size' => 'integer',
            'page_count' => 'integer',
            'word_count' => 'integer',
            'char_count' => 'integer',
            'is_truncated' => 'boolean',
            'processed_at' => 'datetime',
        ];
    }

    public function hasFile(): bool
    {
        return $this->file_path !== null;
    }

    /**
     * Safe file name for downloads: the original name if there is one,
     * otherwise one derived from the title. Never contains a path.
     */
    public function downloadName(): string
    {
        $extension = $this->source->extension() ?? 'txt';
        $base = pathinfo((string) $this->original_name, PATHINFO_FILENAME);
        $base = Str::slug($base !== '' ? $base : $this->title) ?: 'material';

        return Str::limit($base, 100, '').'.'.$extension;
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * Topics extracted from this material by the AI (pivot material_topic),
     * in the order the AI listed them.
     *
     * @return BelongsToMany<Topic, $this>
     */
    public function topics(): BelongsToMany
    {
        return $this->belongsToMany(Topic::class)->withPivot('position')->withTimestamps()->orderByPivot('position');
    }

    /** @return HasMany<AiGeneration, $this> */
    public function aiGenerations(): HasMany
    {
        return $this->hasMany(AiGeneration::class);
    }

    /** @return HasOne<Summary, $this> */
    public function summary(): HasOne
    {
        return $this->hasOne(Summary::class);
    }

    /** @return HasMany<Flashcard, $this> */
    public function flashcards(): HasMany
    {
        return $this->hasMany(Flashcard::class);
    }

    /** @return HasMany<Quiz, $this> */
    public function quizzes(): HasMany
    {
        return $this->hasMany(Quiz::class);
    }

    /** @return HasMany<AiUsageLog, $this> */
    public function aiUsageLogs(): HasMany
    {
        return $this->hasMany(AiUsageLog::class);
    }
}
