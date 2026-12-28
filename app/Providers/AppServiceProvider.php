<?php

namespace App\Providers;

use App\Services\Ai\Contracts\AiProvider;
use App\Services\Ai\GeminiProvider;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Pagination\Paginator;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;
use InvalidArgumentException;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        // The AI provider (server-side only). Only Gemini exists today.
        $this->app->bind(AiProvider::class, fn ($app) => match (config('studymate.ai.provider', 'gemini')) {
            'gemini' => $app->make(GeminiProvider::class),
            default => throw new InvalidArgumentException('Unknown AI_PROVIDER "'.config('studymate.ai.provider').'".'),
        });
    }

    public function boot(): void
    {
        $this->configureModels();
        $this->configurePasswordRules();
        $this->configureRateLimiting();

        // Design-system pagination (resources/views/pagination/default.blade.php).
        Paginator::defaultView('pagination.default');
    }

    /**
     * Catch N+1 queries and mass-assignment mistakes early, outside production.
     */
    private function configureModels(): void
    {
        $strict = ! $this->app->isProduction();

        Model::preventLazyLoading($strict);
        Model::preventSilentlyDiscardingAttributes($strict);
    }

    private function configurePasswordRules(): void
    {
        Password::defaults(fn () => Password::min(8)->letters()->numbers());
    }

    /**
     * Named limiters. Limits are documented in docs/API_CONTRACT.md.
     */
    private function configureRateLimiting(): void
    {
        // Every /api/v1 request: per user when signed in, otherwise per IP.
        RateLimiter::for('api', fn (Request $request) => Limit::perMinute(60)
            ->by($request->user()?->getAuthIdentifier() ?: $request->ip()));

        // Login (web + API): slows down password guessing on one account
        // and credential stuffing from one IP.
        RateLimiter::for('login', fn (Request $request) => [
            Limit::perMinute(5)->by('login:'.Str::lower((string) $request->input('email')).'|'.$request->ip()),
            Limit::perMinute(20)->by('login-ip:'.$request->ip()),
        ]);

        // Registration (web + API): per IP.
        RateLimiter::for('register', fn (Request $request) => Limit::perMinute(5)->by('register:'.$request->ip()));

        // Password change (web + API): limits guessing the current password
        // from a stolen session or token.
        RateLimiter::for('password', fn (Request $request) => Limit::perMinute(5)
            ->by('password:'.($request->user()?->getAuthIdentifier() ?: $request->ip())));

        // Starting an AI generation (summary / flashcards / quiz, web + API): per user.
        // The daily quota and the cooldown between generations are separate (AiQuota).
        RateLimiter::for('ai', fn (Request $request) => Limit::perMinute(
            (int) config('studymate.ai.requests_per_minute', 6),
        )->by('ai:'.($request->user()?->getAuthIdentifier() ?: $request->ip())));

        // Submitting a quiz attempt (web + API): per user.
        RateLimiter::for('quiz-submit', fn (Request $request) => Limit::perMinute(
            (int) config('studymate.quiz.submits_per_minute', 20),
        )->by('quiz-submit:'.($request->user()?->getAuthIdentifier() ?: $request->ip())));

        // Reports of wrong AI output.
        RateLimiter::for('ai-report', fn (Request $request) => Limit::perMinute(10)
            ->by('ai-report:'.($request->user()?->getAuthIdentifier() ?: $request->ip())));

        // New materials (file upload or pasted text, web + API): per user.
        RateLimiter::for('uploads', fn (Request $request) => Limit::perMinute(
            (int) config('studymate.materials.uploads_per_minute', 10),
        )->by('uploads:'.($request->user()?->getAuthIdentifier() ?: $request->ip())));
    }
}
