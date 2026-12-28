<?php

namespace Database\Factories;

use App\Enums\Difficulty;
use App\Models\Question;
use App\Models\Quiz;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Question>
 */
class QuestionFactory extends Factory
{
    public function definition(): array
    {
        return [
            'quiz_id' => Quiz::factory(),
            'topic_id' => null,
            'position' => 0,
            'text' => rtrim(fake()->sentence(), '.').'?',
            'options' => fake()->words(4),
            'correct_index' => fake()->numberBetween(0, 3),
            'explanation' => fake()->sentence(),
            'difficulty' => fake()->randomElement(Difficulty::cases()),
        ];
    }
}
