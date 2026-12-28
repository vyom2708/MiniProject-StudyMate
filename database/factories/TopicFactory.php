<?php

namespace Database\Factories;

use App\Models\Material;
use App\Models\Topic;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Topic>
 */
class TopicFactory extends Factory
{
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'material_id' => null,
            'subject' => fake()->randomElement(['Biology', 'Physics', 'Chemistry', 'History', 'Mathematics']),
            'name' => ucfirst(fake()->unique()->words(2, true)),
        ];
    }

    /** Attach the topic to a material owned by the same user. */
    public function withMaterial(): static
    {
        // Deferred closure: runs after user_id has been resolved to a real id.
        return $this->state(fn () => [
            'material_id' => fn (array $attributes) => Material::factory()->state([
                'user_id' => $attributes['user_id'],
                'subject' => $attributes['subject'],
            ]),
        ]);
    }
}
