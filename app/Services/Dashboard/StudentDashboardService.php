<?php

namespace App\Services\Dashboard;

use App\Enums\MasteryLevel;
use App\Enums\MaterialStatus;
use App\Enums\RevisionTaskStatus;
use App\Models\User;

/**
 * Real, per-student numbers for the dashboard. Every figure is computed from
 * the database; nothing is invented.
 */
class StudentDashboardService
{
    /**
     * @return array{materials: int, ready_materials: int, pending_materials: int, quizzes_completed: int, average_accuracy: ?float, revisions_due: int, weak_topics: int}
     */
    public function overviewFor(User $user): array
    {
        $byStatus = $user->materials()
            ->selectRaw('status, COUNT(*) as aggregate')
            ->groupBy('status')
            ->pluck('aggregate', 'status');

        $count = fn (MaterialStatus ...$statuses) => (int) collect($statuses)
            ->sum(fn (MaterialStatus $status) => $byStatus[$status->value] ?? 0);

        $attempts = $user->quizAttempts()->whereNotNull('submitted_at')
            ->selectRaw('COUNT(*) as completed, COALESCE(SUM(score), 0) as correct, COALESCE(SUM(total), 0) as answered')
            ->toBase()->first();

        return [
            'materials' => (int) $byStatus->sum(),
            'ready_materials' => $count(MaterialStatus::Ready),
            'pending_materials' => $count(MaterialStatus::Uploaded, MaterialStatus::Processing),
            'quizzes_completed' => (int) $attempts->completed,
            // Correct answers out of all questions, so long quizzes weigh more. Null = no quiz yet.
            'average_accuracy' => $attempts->answered > 0 ? round($attempts->correct / $attempts->answered * 100, 1) : null,
            'revisions_due' => $user->revisionTasks()
                ->where('status', RevisionTaskStatus::Pending)
                ->whereDate('due_date', '<=', today())
                ->count(),
            'weak_topics' => $user->topicPerformances()->where('level', MasteryLevel::Weak)->count(),
        ];
    }
}
