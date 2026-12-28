<?php

namespace App\Services\Admin;

use App\Enums\UserRole;
use App\Enums\UserStatus;
use App\Models\AiUsageLog;
use App\Models\User;

class AdminOverviewService
{
    /**
     * @return array{students: int, admins: int, suspended: int, ai_requests: int}
     */
    public function overview(): array
    {
        return [
            'students' => User::query()->where('role', UserRole::Student)->count(),
            'admins' => User::query()->where('role', UserRole::Admin)->count(),
            'suspended' => User::query()->where('status', UserStatus::Suspended)->count(),
            'ai_requests' => AiUsageLog::query()->count(),
        ];
    }
}
