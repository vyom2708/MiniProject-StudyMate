<?php

namespace Database\Factories;

use App\Enums\AiReportArtifact;
use App\Models\AiReport;
use App\Models\Summary;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<AiReport>
 */
class AiReportFactory extends Factory
{
    public function definition(): array
    {
        $summary = Summary::factory()->create();

        return [
            'user_id' => $summary->user_id,
            'material_id' => $summary->material_id,
            'artifact_type' => AiReportArtifact::Summary,
            'artifact_id' => $summary->id,
            'reason' => fake()->sentence(),
            'status' => 'open',
        ];
    }
}
