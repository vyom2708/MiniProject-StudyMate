<?php

namespace App\Http\Requests\Quizzes;

use App\Models\Quiz;
use App\Services\Ai\Prompts\QuizPrompt;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

/**
 * POST quizzes/{id}/attempts. Only the answers are read from the client; a
 * score or correctness flag in the body is ignored.
 */
class SubmitAttemptRequest extends FormRequest
{
    private const MAX_SECONDS = 86400;

    public function authorize(): bool
    {
        return true; // Ownership: QuizPolicy on the route.
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'client_uuid' => ['required', 'string', 'uuid'],
            'answers' => ['present', 'array', 'list', 'max:100'],
            'answers.*' => ['array'],
            'answers.*.question_id' => ['required', 'integer', 'distinct'],
            // Null or missing = skipped.
            'answers.*.selected_index' => ['nullable', 'integer', 'between:0,'.(QuizPrompt::OPTIONS - 1)],
            'started_at' => ['required', 'date', 'after:2020-01-01'],
            'time_spent_seconds' => ['required', 'integer', 'min:0'],
        ];
    }

    /**
     * Every answered question must belong to this quiz.
     *
     * @return array<int, Closure>
     */
    public function after(): array
    {
        return [function (Validator $validator) {
            /** @var Quiz $quiz */
            $quiz = $this->route('quiz');

            if ($validator->errors()->isNotEmpty() || ! $quiz->isReady()) {
                return; // Not ready: AttemptService answers 409.
            }

            $ids = $quiz->questions()->pluck('id')->all();

            foreach ($this->input('answers') as $i => $answer) {
                if (! in_array((int) $answer['question_id'], $ids, true)) {
                    $validator->errors()->add("answers.{$i}.question_id", 'This question does not belong to this quiz.');
                }
            }
        }];
    }

    public function clientUuid(): string
    {
        return mb_strtolower($this->validated('client_uuid'));
    }

    /**
     * @return array<int, int|null> question id => selected option
     */
    public function answers(): array
    {
        $answers = [];

        foreach ($this->validated('answers') as $answer) {
            $selected = $answer['selected_index'] ?? null;
            $answers[(int) $answer['question_id']] = $selected !== null ? (int) $selected : null;
        }

        return $answers;
    }

    public function startedAt(): CarbonImmutable
    {
        return CarbonImmutable::parse($this->validated('started_at'));
    }

    /** Capped at a day: a quiz left open for longer must still be accepted. */
    public function timeSpentSeconds(): int
    {
        return min(self::MAX_SECONDS, (int) $this->validated('time_spent_seconds'));
    }
}
