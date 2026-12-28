<?php

namespace Database\Factories;

use App\Enums\RevisionTaskStatus;
use App\Models\RevisionTask;
use App\Models\Topic;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<RevisionTask>
 */
class RevisionTaskFactory extends Factory
{
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'topic_id' => fn (array $attributes) => Topic::factory()->state(['user_id' => $attributes['user_id']]),
            'due_date' => now()->addDays(fake()->numberBetween(0, 7))->toDateString(),
            'status' => RevisionTaskStatus::Pending,
            'reason' => 'Accuracy below 50% on this topic.',
            'completed_at' => null,
        ];
    }

    public function done(): static
    {
        return $this->state(fn () => [
            'status' => RevisionTaskStatus::Done,
            'completed_at' => now(),
        ]);
    }
}
