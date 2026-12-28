<?php

namespace App\Http\Resources;

use App\Models\Quiz;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A quiz without its questions (lists). Load it through QuizService so
 * material, topic and the attempt stats are there.
 *
 * @mixin Quiz
 */
class QuizResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'title' => $this->title,
            'difficulty' => $this->difficulty->value,
            'question_count' => $this->question_count,
            'status' => $this->currentStatus()->value,
            'material' => $this->material === null ? null : [
                'id' => $this->material->id,
                'title' => $this->material->title,
                'subject' => $this->material->subject,
            ],
            'topic' => $this->topic === null ? null : ['id' => $this->topic->id, 'name' => $this->topic->name],
            'time_limit_seconds' => $this->timeLimitSeconds(),
            'attempts_count' => (int) $this->attempts_count,
            'best_score' => $this->best_score !== null ? (int) $this->best_score : null,
            'best_percentage' => $this->best_percentage !== null ? (float) $this->best_percentage : null,
            'generation' => AiGenerationResource::fields($this->resource, 'quiz'),
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
