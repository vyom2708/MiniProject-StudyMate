<?php

namespace Database\Factories;

use App\Models\AttemptAnswer;
use App\Models\Question;
use App\Models\QuizAttempt;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<AttemptAnswer>
 */
class AttemptAnswerFactory extends Factory
{
    public function definition(): array
    {
        return [
            'quiz_attempt_id' => QuizAttempt::factory(),
            // The question must belong to the attempt's quiz.
            'question_id' => fn (array $attributes) => Question::factory()->state([
                'quiz_id' => QuizAttempt::query()->findOrFail($attributes['quiz_attempt_id'])->quiz_id,
            ]),
            'selected_index' => fake()->numberBetween(0, 3),
            'is_correct' => fake()->boolean(),
            'time_taken_seconds' => fake()->numberBetween(5, 90),
        ];
    }
}
