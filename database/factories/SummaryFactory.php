<?php

namespace Database\Factories;

use App\Models\Material;
use App\Models\Summary;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Summary>
 */
class SummaryFactory extends Factory
{
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'material_id' => fn (array $attributes) => Material::factory()->ready()->state(['user_id' => $attributes['user_id']]),
            'summary' => fake()->paragraphs(2, true),
            'key_points' => fake()->sentences(4),
            'key_terms' => [['term' => ucfirst(fake()->word()), 'definition' => fake()->sentence()]],
            'provider' => 'gemini',
            'model' => 'test-model',
        ];
    }
}
