<?php

namespace App\Http\Resources;

use App\Models\AttemptAnswer;
use App\Services\Quizzes\AttemptResult;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Full result of a submitted attempt. The only resource that contains correct
 * answers and explanations; it is built from an AttemptResult, which
 * AttemptService::result() refuses to create before submission.
 *
 * @property AttemptResult $resource
 */
class QuizResultResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return (new QuizAttemptResource($this->resource->attempt))->toArray($request) + [
            'correct_count' => $this->resource->counts['correct'],
            'incorrect_count' => $this->resource->counts['incorrect'],
            'skipped_count' => $this->resource->counts['skipped'],
            'topics' => $this->resource->topics->map(fn (array $row) => [
                'topic' => $row['topic'] === null ? null : ['id' => $row['topic']->id, 'name' => $row['topic']->name],
                'correct' => $row['correct'],
                'total' => $row['total'],
                'percentage' => $row['percentage'],
            ])->all(),
            'questions' => $this->resource->answers->map(fn (AttemptAnswer $answer) => [
                'id' => $answer->question->id,
                'position' => $answer->question->position,
                'text' => $answer->question->text,
                'options' => $answer->question->options,
                'difficulty' => $answer->question->difficulty->value,
                'topic' => $answer->question->topic === null ? null : [
                    'id' => $answer->question->topic->id,
                    'name' => $answer->question->topic->name,
                ],
                'result' => $answer->status()->value,
                'selected_index' => $answer->selected_index,
                'correct_index' => $answer->question->correct_index,
                'is_correct' => $answer->is_correct,
                'explanation' => $answer->question->explanation,
            ])->all(),
        ];
    }
}
