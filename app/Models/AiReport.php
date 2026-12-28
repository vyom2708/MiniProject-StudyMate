<?php

namespace App\Models;

use App\Enums\AiReportArtifact;
use Database\Factories\AiReportFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A student's report of wrong or unhelpful AI output.
 *
 * @property AiReportArtifact $artifact_type
 */
#[Fillable(['artifact_type', 'artifact_id', 'reason'])]
class AiReport extends Model
{
    /** @use HasFactory<AiReportFactory> */
    use HasFactory;

    protected $attributes = [
        'status' => 'open',
    ];

    protected function casts(): array
    {
        return [
            'artifact_type' => AiReportArtifact::class,
            'artifact_id' => 'integer',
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
}
