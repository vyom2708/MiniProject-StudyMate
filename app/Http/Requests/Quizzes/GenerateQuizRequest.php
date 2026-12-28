<?php

namespace App\Http\Requests\Quizzes;

use App\Enums\QuizDifficulty;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * POST materials/{id}/quizzes: `count` (5-30, default 10), `difficulty`
 * (default mixed) and an optional `topic_id` from the material's topics.
 */
class GenerateQuizRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // Ownership: MaterialPolicy on the route.
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $min = (int) config('studymate.quiz.min', 5);
        $max = (int) config('studymate.quiz.max', 30);

        return [
            'count' => ['sometimes', 'nullable', 'integer', "between:{$min},{$max}"],
            'difficulty' => ['sometimes', 'nullable', 'string', Rule::enum(QuizDifficulty::class)],
            'topic_id' => [
                'sometimes', 'nullable', 'integer',
                // The material is the user's own, so this never matches someone else's topic.
                Rule::exists('material_topic', 'topic_id')->where('material_id', $this->route('material')->id),
            ],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'count.between' => 'Choose between :min and :max questions.',
            'topic_id.exists' => 'Choose one of the topics of this material.',
        ];
    }

    public function questionCount(): int
    {
        return (int) ($this->validated('count') ?? config('studymate.quiz.default', 10));
    }

    public function difficulty(): QuizDifficulty
    {
        return QuizDifficulty::from($this->validated('difficulty') ?? QuizDifficulty::Mixed->value);
    }

    public function topicId(): ?int
    {
        $id = $this->validated('topic_id');

        return $id !== null ? (int) $id : null;
    }
}
