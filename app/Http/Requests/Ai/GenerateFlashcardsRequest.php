<?php

namespace App\Http\Requests\Ai;

use Illuminate\Foundation\Http\FormRequest;

/**
 * POST materials/{id}/flashcards: `count` (5-30, default 10) and `regenerate`.
 */
class GenerateFlashcardsRequest extends FormRequest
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
        $min = (int) config('studymate.ai.flashcards.min', 5);
        $max = (int) config('studymate.ai.flashcards.max', 30);

        return [
            'count' => ['sometimes', 'nullable', 'integer', "between:{$min},{$max}"],
            'regenerate' => ['sometimes', 'boolean'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'count.between' => 'Choose between :min and :max flashcards.',
        ];
    }

    public function cardCount(): int
    {
        $count = $this->validated('count');

        return $count !== null ? (int) $count : (int) config('studymate.ai.flashcards.default', 10);
    }

    public function regenerate(): bool
    {
        return $this->boolean('regenerate');
    }
}
