<?php

namespace Database\Factories;

use App\Models\Flashcard;
use App\Models\Material;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Flashcard>
 */
class FlashcardFactory extends Factory
{
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'material_id' => fn (array $attributes) => Material::factory()->ready()->state(['user_id' => $attributes['user_id']]),
            'topic_id' => null,
            'front' => rtrim(fake()->sentence(), '.').'?',
            'back' => fake()->sentence(),
            'ease_factor' => 2.50,
            'interval_days' => 0,
            'repetitions' => 0,
            'due_at' => now(),
            'last_reviewed_at' => null,
        ];
    }
}
