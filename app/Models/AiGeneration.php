<?php

namespace App\Models;

use App\Enums\AiArtifactType;
use App\Enums\AiGenerationStatus;
use App\Models\Concerns\HasGenerationStatus;
use Database\Factories\AiGenerationFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Generation status of one AI artifact (summary, flashcards or topics) of a
 * material. The metadata (provider, model, input_chars, ...) describes the
 * content currently saved: it is only written when a generation succeeds, so
 * a failed regeneration keeps describing the previous, still-shown result.
 *
 * @property AiArtifactType $type
 * @property AiGenerationStatus $status
 */
#[Fillable(['type', 'options'])]
class AiGeneration extends Model
{
    /** @use HasFactory<AiGenerationFactory> */
    use HasFactory, HasGenerationStatus;

    protected $attributes = [
        'status' => 'pending',
        'is_partial' => false,
    ];

    protected function casts(): array
    {
        return [
            'type' => AiArtifactType::class,
            'status' => AiGenerationStatus::class,
            'options' => 'array',
            'is_partial' => 'boolean',
            'input_chars' => 'integer',
            'source_chars' => 'integer',
            'chunk_count' => 'integer',
            'request_count' => 'integer',
            'generated_at' => 'datetime',
            'started_at' => 'datetime',
            'finished_at' => 'datetime',
        ];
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

    public function requestedCount(): ?int
    {
        $count = $this->options['count'] ?? null;

        return is_numeric($count) ? (int) $count : null;
    }
}
