<?php

namespace App\Console\Commands;

use App\Exceptions\Ai\AiException;
use App\Services\Ai\AiClient;
use App\Services\Ai\Prompts\HealthCheckPrompt;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

/**
 * Makes one tiny real AI call (structured JSON output) to check that the API
 * key and model work. Never prints the key. The call is logged in
 * ai_usage_logs as feature "health_check" (no user, not counted in quotas).
 */
#[Signature('studymate:ai-check')]
#[Description('Make one tiny real AI request to check GEMINI_API_KEY and GEMINI_MODEL')]
class AiCheckCommand extends Command
{
    public function handle(AiClient $ai): int
    {
        $provider = $ai->provider();
        $key = trim((string) config('services.gemini.api_key'));

        $this->newLine();
        $this->line('  <options=bold>StudyMate AI check</>');
        $this->line('  Provider   '.$provider->name());
        $this->line('  Model      '.($provider->model() ?? '<fg=red>not set (GEMINI_MODEL)</>'));
        $this->line('  API key    '.($key !== '' ? 'set ('.mb_strlen($key).' characters, not shown)' : '<fg=red>not set (GEMINI_API_KEY)</>'));
        $this->line('  Timeout    '.config('studymate.ai.timeout').' s, retries '.config('studymate.ai.retries'));
        $this->newLine();

        if (! $provider->isConfigured()) {
            $this->components->error('AI is not configured.');
            $this->line('  Set GEMINI_API_KEY and GEMINI_MODEL in .env (key: https://aistudio.google.com/apikey,');
            $this->line('  models: https://ai.google.dev/gemini-api/docs/models), then run: php artisan config:clear');

            return self::FAILURE;
        }

        $started = hrtime(true);

        try {
            $result = $ai->run(new HealthCheckPrompt);
        } catch (AiException $e) {
            $this->components->error('The AI request failed: '.$e->errorCode());
            $this->line('  '.$this->advice($e));
            $this->line('  <fg=gray>Detail: '.$e->detail().'</>');

            return self::FAILURE;
        }

        $ms = (int) round((hrtime(true) - $started) / 1_000_000);
        $tokens = $result->response?->totalTokens !== null
            ? " Tokens: {$result->response->promptTokens} in, {$result->response->completionTokens} out."
            : '';

        $this->components->info("It works. {$provider->name()} answered \"{$result->data['reply']}\" in {$ms} ms (model {$result->model}).{$tokens}");

        return self::SUCCESS;
    }

    private function advice(AiException $e): string
    {
        return match ($e->errorCode()) {
            'provider_auth' => 'The API key was rejected. Check GEMINI_API_KEY (no quotes or spaces), then php artisan config:clear.',
            'model_not_found' => 'The model was not found. Pick a current model id from https://ai.google.dev/gemini-api/docs/models for GEMINI_MODEL.',
            'provider_quota' => 'The key is rate-limited or out of quota. Wait a minute, or check your quota in Google AI Studio.',
            'timeout' => 'No answer in time. Check your internet connection or raise AI_TIMEOUT.',
            'provider_unavailable' => 'Gemini could not be reached or is having problems. Check your connection and try again.',
            'provider_error' => 'Gemini rejected the request. The detail below says why (for example an unsupported model or field).',
            'safety_block' => 'Gemini blocked the test answer. Try again; if it persists, try another model.',
            'malformed_output' => 'Gemini answered, but not with the expected JSON. Try another model.',
            default => 'See the detail below.',
        };
    }
}
