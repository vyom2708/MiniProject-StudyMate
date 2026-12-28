<?php

namespace App\Services\Ai;

use App\Enums\AiRequestStatus;
use App\Exceptions\Ai\AiException;
use App\Exceptions\Ai\AiMalformedOutputException;
use App\Models\AiUsageLog;
use App\Models\Material;
use App\Models\User;
use App\Services\Ai\Contracts\AiProvider;
use App\Services\Ai\Prompts\Prompt;
use Throwable;

/**
 * Runs one prompt against the configured provider:
 *  - every provider call is written to ai_usage_logs (success or failure,
 *    tokens, latency, error code), never the key or the material text;
 *  - the decoded JSON is validated by the prompt; malformed output is
 *    retried once with a correction note, then rejected.
 */
class AiClient
{
    /** One retry after malformed output. */
    private const MAX_ATTEMPTS = 2;

    public function __construct(private readonly AiProvider $provider) {}

    public function provider(): AiProvider
    {
        return $this->provider;
    }

    /**
     * @throws AiException
     */
    public function run(Prompt $prompt, ?User $user = null, ?Material $material = null): AiResult
    {
        $request = new AiRequest(
            system: $prompt->system(),
            prompt: $prompt->user(),
            schema: $prompt->schema(),
            maxOutputTokens: $prompt->maxOutputTokens() ?? (int) config('studymate.ai.max_output_tokens', 8192),
            temperature: (float) config('studymate.ai.temperature', 0.3),
        );

        for ($attempt = 1; ; $attempt++) {
            $response = null;
            $started = hrtime(true);

            try {
                $response = $this->provider->generateJson($request);
                $data = $prompt->validate($response->data);
            } catch (AiMalformedOutputException $e) {
                $this->log($prompt, $user, $material, $started, $response, $e);

                if ($attempt >= self::MAX_ATTEMPTS) {
                    throw $e;
                }

                $request = new AiRequest(
                    system: $request->system,
                    prompt: $prompt->user()."\n\nIMPORTANT: your previous answer was rejected (".$e->detail().'). Answer again with JSON that follows the schema exactly.',
                    schema: $request->schema,
                    maxOutputTokens: $request->maxOutputTokens,
                    temperature: $request->temperature,
                );

                continue;
            } catch (AiException $e) {
                $this->log($prompt, $user, $material, $started, $response, $e);

                throw $e;
            }

            $this->log($prompt, $user, $material, $started, $response);

            return new AiResult($data, $this->provider->name(), $response->model, $attempt, $response);
        }
    }

    private function log(Prompt $prompt, ?User $user, ?Material $material, int|float $started, ?AiResponse $response, ?AiException $error = null): void
    {
        try {
            $log = new AiUsageLog([
                'feature' => $prompt->feature(),
                'provider' => $this->provider->name(),
                'model' => mb_substr($response?->model ?? $this->provider->model() ?? 'unknown', 0, 100),
                'prompt_tokens' => $response?->promptTokens,
                'completion_tokens' => $response?->completionTokens,
                'total_tokens' => $response?->totalTokens,
                'latency_ms' => (int) round((hrtime(true) - $started) / 1_000_000),
                'status' => $error === null ? AiRequestStatus::Success : AiRequestStatus::Failed,
                'error_code' => $error?->errorCode(),
                'error_message' => $error?->detail(),
            ]);
            $log->forceFill(['user_id' => $user?->id, 'material_id' => $material?->id])->save();
        } catch (Throwable $e) {
            // Logging must never hide the real result or error.
            report($e);
        }
    }
}
