<?php

namespace App\Http\Resources;

use App\Models\Question;
use Illuminate\Http\Request;

/**
 * A quiz to take: its questions WITHOUT the correct answer or explanation.
 * Those exist only in QuizResultResource, after the attempt is submitted.
 */
class QuizForAttemptResource extends QuizResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return parent::toArray($request) + ['questions' => $this->questionsForAttempt()];
    }

    /**
     * Also used by the website's quiz page, so both send the same safe fields.
     *
     * @return list<array<string, mixed>>
     */
    public function questionsForAttempt(): array
    {
        return $this->questions->map(fn (Question $question) => [
            'id' => $question->id,
            'position' => $question->position,
            'text' => $question->text,
            'options' => $question->options,
            'difficulty' => $question->difficulty->value,
            'topic' => $question->topic === null ? null : ['id' => $question->topic->id, 'name' => $question->topic->name],
        ])->values()->all();
    }
}
