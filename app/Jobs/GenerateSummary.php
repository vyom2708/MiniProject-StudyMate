<?php

namespace App\Jobs;

use App\Models\AiGeneration;
use App\Models\Material;
use App\Models\User;
use App\Services\Ai\AiArtifactStore;
use App\Services\Ai\Generators\SummaryGenerator;
use App\Services\Ai\MaterialInput;

/**
 * Summary + key points + key terms (+ topics on the first AI run).
 */
class GenerateSummary extends GenerateAiArtifact
{
    protected function generate(AiGeneration $generation, Material $material, User $user, AiArtifactStore $store): void
    {
        $input = MaterialInput::fromMaterial($material);
        $result = app(SummaryGenerator::class)->generate($material, $user, $input);

        $store->saveSummary($generation, $material, $user, $result['data'], $result['meta']);
    }
}
