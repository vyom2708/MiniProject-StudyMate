<?php

namespace App\Services\Ai;

use App\Enums\AiRequestStatus;
use App\Exceptions\Ai\AiRequestRejected;
use App\Models\AiUsageLog;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\RateLimiter;

/**
 * Daily AI request quota (per student and optionally site-wide) and the
 * cooldown between two generations. Counted from ai_usage_logs: calls that
 * reached the model (successes, malformed or blocked answers). Calls that
 * failed because the provider was down, timed out or out of quota are free.
 */
class AiQuota
{
    /** Error codes of calls that still used the provider. */
    private const COUNTED_ERRORS = ['malformed_output', 'safety_block'];

    public function dailyLimit(): int
    {
        return max(0, (int) config('studymate.ai.daily_requests_per_user', 40));
    }

    public function usedToday(User $user): int
    {
        return $this->countedToday()->where('user_id', $user->id)->count();
    }

    public function remainingToday(User $user): int
    {
        return max(0, $this->dailyLimit() - $this->usedToday($user));
    }

    public function resetsAt(): CarbonImmutable
    {
        return CarbonImmutable::tomorrow();
    }

    public function cooldownSeconds(): int
    {
        return max(0, (int) config('studymate.ai.cooldown_seconds', 15));
    }

    /** Seconds until this student may start another generation. */
    public function cooldownRemaining(User $user): int
    {
        $key = $this->cooldownKey($user);

        return $this->cooldownSeconds() > 0 && RateLimiter::tooManyAttempts($key, 1)
            ? max(1, RateLimiter::availableIn($key))
            : 0;
    }

    public function startCooldown(User $user): void
    {
        if ($this->cooldownSeconds() > 0) {
            RateLimiter::hit($this->cooldownKey($user), $this->cooldownSeconds());
        }
    }

    /**
     * @throws AiRequestRejected
     */
    public function ensureAllowed(User $user, int $calls): void
    {
        $global = config('studymate.ai.daily_requests_global');
        if ($global !== null && $this->countedToday()->count() + $calls > (int) $global) {
            throw new AiRequestRejected(
                'StudyMate has reached its AI limit for today. Please try again tomorrow.',
                429,
                'global_quota',
                ['Retry-After' => (string) $this->secondsUntilReset()],
            );
        }

        $remaining = $this->remainingToday($user);
        if ($calls > $remaining) {
            $message = $remaining === 0
                ? 'You have used all your AI requests for today. They reset at midnight.'
                : "This needs {$calls} AI requests and you have {$remaining} left today. They reset at midnight.";

            throw new AiRequestRejected($message, 429, 'daily_quota', ['Retry-After' => (string) $this->secondsUntilReset()]);
        }

        $wait = $this->cooldownRemaining($user);
        if ($wait > 0) {
            throw new AiRequestRejected(
                "Please wait {$wait} seconds before generating again.",
                429,
                'cooldown',
                ['Retry-After' => (string) $wait],
            );
        }
    }

    /**
     * @return array{daily_limit: int, used_today: int, remaining_today: int, resets_at: string, cooldown_seconds: int, available_in_seconds: int}
     */
    public function summary(User $user): array
    {
        $used = $this->usedToday($user);

        return [
            'daily_limit' => $this->dailyLimit(),
            'used_today' => $used,
            'remaining_today' => max(0, $this->dailyLimit() - $used),
            'resets_at' => $this->resetsAt()->toIso8601String(),
            'cooldown_seconds' => $this->cooldownSeconds(),
            'available_in_seconds' => $this->cooldownRemaining($user),
        ];
    }

    /**
     * @return Builder<AiUsageLog>
     */
    private function countedToday(): Builder
    {
        return AiUsageLog::query()
            ->where('created_at', '>=', CarbonImmutable::today())
            ->where(fn (Builder $q) => $q
                ->where('status', AiRequestStatus::Success)
                ->orWhereIn('error_code', self::COUNTED_ERRORS));
    }

    private function secondsUntilReset(): int
    {
        return max(1, (int) now()->diffInSeconds($this->resetsAt(), true));
    }

    private function cooldownKey(User $user): string
    {
        return 'ai-cooldown:'.$user->id;
    }
}
