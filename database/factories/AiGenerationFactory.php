<?php

namespace Database\Factories;

use App\Enums\AiArtifactType;
use App\Enums\AiGenerationStatus;
use App\Models\AiGeneration;
use App\Models\Material;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<AiGeneration>
 */
class AiGenerationFactory extends Factory
{
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'material_id' => fn (array $attributes) => Material::factory()->ready()->state(['user_id' => $attributes['user_id']]),
            'type' => AiArtifactType::Summary,
            'status' => AiGenerationStatus::Ready,
            'options' => null,
            'provider' => 'gemini',
            'model' => 'test-model',
            'input_chars' => 1200,
            'source_chars' => 1200,
            'is_partial' => false,
            'chunk_count' => 1,
            'request_count' => 1,
            'generated_at' => now(),
            'started_at' => now(),
            'finished_at' => now(),
        ];
    }

    public function failed(string $code = 'provider_unavailable', string $message = 'The AI service is not available right now.'): static
    {
        return $this->state(fn () => [
            'status' => AiGenerationStatus::Failed,
            'error_code' => $code,
            'error_message' => $message,
        ]);
    }
}
