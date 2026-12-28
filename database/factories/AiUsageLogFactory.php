<?php

namespace Database\Factories;

use App\Enums\AiFeature;
use App\Enums\AiRequestStatus;
use App\Models\AiUsageLog;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<AiUsageLog>
 */
class AiUsageLogFactory extends Factory
{
    public function definition(): array
    {
        $prompt = fake()->numberBetween(500, 8000);
        $completion = fake()->numberBetween(100, 2000);

        return [
            'user_id' => User::factory(),
            'material_id' => null,
            'feature' => fake()->randomElement(AiFeature::cases()),
            'model' => 'gemini-2.5-flash',
            'prompt_tokens' => $prompt,
            'completion_tokens' => $completion,
            'total_tokens' => $prompt + $completion,
            'latency_ms' => fake()->numberBetween(400, 6000),
            'status' => AiRequestStatus::Success,
            'error_message' => null,
        ];
    }

    public function failed(): static
    {
        return $this->state(fn () => [
            'status' => AiRequestStatus::Failed,
            'completion_tokens' => null,
            'total_tokens' => null,
            'error_message' => 'Upstream timeout',
        ]);
    }
}
