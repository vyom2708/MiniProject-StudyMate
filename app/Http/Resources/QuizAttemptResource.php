<?php

namespace App\Http\Resources;

use App\Models\QuizAttempt;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A submitted attempt without its questions (history lists).
 *
 * @mixin QuizAttempt
 */
class QuizAttemptResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'client_uuid' => $this->client_uuid,
            'quiz' => [
                'id' => $this->quiz->id,
                'title' => $this->quiz->title,
                'difficulty' => $this->quiz->difficulty->value,
                'material' => $this->quiz->material === null ? null : [
                    'id' => $this->quiz->material->id,
                    'title' => $this->quiz->material->title,
                    'subject' => $this->quiz->material->subject,
                ],
            ],
            'score' => $this->score,
            'total' => $this->total,
            'percentage' => $this->percentage,
            'time_spent_seconds' => $this->time_spent_seconds,
            'started_at' => $this->started_at?->toIso8601String(),
            'submitted_at' => $this->submitted_at?->toIso8601String(),
        ];
    }
}
