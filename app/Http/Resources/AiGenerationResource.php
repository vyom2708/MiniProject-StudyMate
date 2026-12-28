<?php

namespace App\Http\Resources;

use App\Enums\AiArtifactType;
use App\Models\AiGeneration;
use App\Models\Quiz;

/**
 * Generation status of one artifact. "none" when it was never requested.
 * A stale run (worker died) is reported as failed / "interrupted".
 */
final class AiGenerationResource
{
    /**
     * @return array<string, mixed>
     */
    public static function make(?AiGeneration $generation, AiArtifactType $type): array
    {
        if ($generation === null || ! $generation->exists) {
            return [
                'type' => $type->value,
                'status' => 'none',
                'error_code' => null,
                'error_message' => null,
                'provider' => null,
                'model' => null,
                'is_partial' => false,
                'input_chars' => null,
                'source_chars' => null,
                'chunk_count' => null,
                'request_count' => null,
                'requested_count' => null,
                'generated_at' => null,
                'started_at' => null,
                'finished_at' => null,
            ];
        }

        return self::fields($generation, $generation->type->value);
    }

    /**
     * The status fields of anything with HasGenerationStatus (also quizzes).
     *
     * @return array<string, mixed>
     */
    public static function fields(AiGeneration|Quiz $generation, string $type): array
    {
        return [
            'type' => $type,
            'status' => $generation->currentStatus()->value,
            'error_code' => $generation->currentErrorCode(),
            'error_message' => $generation->currentErrorMessage(),
            'provider' => $generation->provider,
            'model' => $generation->model,
            'is_partial' => $generation->is_partial,
            'input_chars' => $generation->input_chars,
            'source_chars' => $generation->source_chars,
            'chunk_count' => $generation->chunk_count,
            'request_count' => $generation->request_count,
            'requested_count' => $generation->requestedCount(),
            'generated_at' => $generation->generated_at?->toIso8601String(),
            'started_at' => $generation->started_at?->toIso8601String(),
            'finished_at' => $generation->finished_at?->toIso8601String(),
        ];
    }
}
