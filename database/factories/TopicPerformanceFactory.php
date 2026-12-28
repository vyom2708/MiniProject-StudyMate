<?php

namespace Database\Factories;

use App\Enums\MasteryLevel;
use App\Models\Topic;
use App\Models\TopicPerformance;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<TopicPerformance>
 */
class TopicPerformanceFactory extends Factory
{
    public function definition(): array
    {
        $attempted = fake()->numberBetween(1, 50);
        $correct = fake()->numberBetween(0, $attempted);
        $accuracy = round($correct / $attempted * 100, 2);

        return [
            'user_id' => User::factory(),
            'topic_id' => fn (array $attributes) => Topic::factory()->state(['user_id' => $attributes['user_id']]),
            'attempted' => $attempted,
            'correct' => $correct,
            'recent_accuracy' => $accuracy,
            'overall_accuracy' => $accuracy,
            'level' => match (true) {
                $accuracy < 50 => MasteryLevel::Weak,
                $accuracy < 80 => MasteryLevel::Moderate,
                default => MasteryLevel::Strong,
            },
            'last_attempted_at' => now(),
        ];
    }
}
