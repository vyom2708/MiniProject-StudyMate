<?php

namespace App\Services\Ai;

use App\Enums\AiReportArtifact;
use App\Models\AiReport;
use App\Models\Flashcard;
use App\Models\Question;
use App\Models\Summary;
use App\Models\Topic;
use App\Models\User;
use Illuminate\Database\Eloquent\ModelNotFoundException;

/**
 * Reports of wrong AI output. The artifact must belong to the reporting
 * student; anything else is "not found" (404), exactly like a missing id.
 */
class AiReportService
{
    /**
     * @throws ModelNotFoundException
     */
    public function create(User $user, AiReportArtifact $type, int $artifactId, string $reason): AiReport
    {
        $materialId = match ($type) {
            AiReportArtifact::Summary => Summary::query()->where('user_id', $user->id)->findOrFail($artifactId)->material_id,
            AiReportArtifact::Flashcard => Flashcard::query()->where('user_id', $user->id)->findOrFail($artifactId)->material_id,
            AiReportArtifact::Question => Question::query()
                ->whereRelation('quiz', 'user_id', $user->id)
                ->with('quiz:id,material_id')
                ->findOrFail($artifactId)->quiz->material_id,
            AiReportArtifact::Topic => Topic::query()->where('user_id', $user->id)->findOrFail($artifactId)->material_id,
        };

        $report = new AiReport([
            'artifact_type' => $type,
            'artifact_id' => $artifactId,
            'reason' => $reason,
        ]);
        $report->forceFill(['user_id' => $user->id, 'material_id' => $materialId])->save();

        return $report;
    }
}
