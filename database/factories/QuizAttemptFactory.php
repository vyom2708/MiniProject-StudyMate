<?php

namespace Database\Factories;

use App\Models\Quiz;
use App\Models\QuizAttempt;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<QuizAttempt>
 */
class QuizAttemptFactory extends Factory
{
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'quiz_id' => fn (array $attributes) => Quiz::factory()->state(['user_id' => $attributes['user_id']]),
            'score' => 0,
            'total' => 5,
            'started_at' => now()->subMinutes(10),
            'submitted_at' => null,
            'client_uuid' => fake()->uuid(),
        ];
    }

    public function submitted(): static
    {
        return $this->state(function (array $attributes) {
            $score = fake()->numberBetween(0, $attributes['total']);

            return [
                'score' => $score,
                'percentage' => round($score / max(1, $attributes['total']) * 100, 2),
                'time_spent_seconds' => fake()->numberBetween(30, 900),
                'submitted_at' => now(),
            ];
        });
    }
}
