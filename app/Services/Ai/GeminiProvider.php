<?php

namespace App\Services\Ai;

use App\Exceptions\Ai\AiException;
use App\Exceptions\Ai\AiMalformedOutputException;
use App\Exceptions\Ai\AiQuotaExhaustedException;
use App\Exceptions\Ai\AiSafetyBlockedException;
use App\Exceptions\Ai\AiTimeoutException;
use App\Exceptions\Ai\AiUnavailableException;
use App\Services\Ai\Contracts\AiProvider;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Factory as HttpFactory;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Sleep;

/**
 * Google Gemini (generateContent, structured JSON output). The only class
 * that talks to Gemini. The API key is sent in the x-goog-api-key header, so
 * it never appears in URLs, logs or exception messages.
 *
 * Request: POST {base_url}/models/{model}:generateContent with
 * systemInstruction, contents and generationConfig.responseMimeType =
 * application/json + responseJsonSchema.
 */
class GeminiProvider implements AiProvider
{
    /** HTTP statuses worth retrying with backoff. */
    private const RETRYABLE = [429, 500, 502, 503, 504];

    /** finishReason / blockReason values that mean "blocked by the provider". */
    private const BLOCKED = ['SAFETY', 'BLOCKLIST', 'PROHIBITED_CONTENT', 'SPII', 'RECITATION', 'IMAGE_SAFETY', 'IMAGE_PROHIBITED_CONTENT', 'OTHER'];

    public function __construct(private readonly HttpFactory $http) {}

    public function name(): string
    {
        return 'gemini';
    }

    public function model(): ?string
    {
        $model = trim((string) config('services.gemini.model'));

        return $model !== '' ? $model : null;
    }

    public function isConfigured(): bool
    {
        return $this->apiKey() !== null && $this->model() !== null;
    }

    public function generateJson(AiRequest $request): AiResponse
    {
        $key = $this->apiKey();
        $model = $this->model();

        if ($key === null || $model === null) {
            throw AiUnavailableException::notConfigured(
                $key === null ? 'GEMINI_API_KEY is not set.' : 'GEMINI_MODEL is not set.'
            );
        }

        $url = rtrim((string) config('services.gemini.base_url'), '/').'/models/'.rawurlencode($model).':generateContent';
        $attempts = 1 + max(0, (int) config('studymate.ai.retries', 2));

        for ($attempt = 1; ; $attempt++) {
            try {
                $response = $this->http
                    ->withHeaders(['x-goog-api-key' => $key])
                    ->acceptJson()
                    ->asJson()
                    ->timeout((int) config('studymate.ai.timeout', 60))
                    ->connectTimeout((int) config('studymate.ai.connect_timeout', 10))
                    ->post($url, $this->body($request));
            } catch (ConnectionException $e) {
                if ($this->isTimeout($e)) {
                    // Not retried: a second wait of AI_TIMEOUT seconds rarely helps.
                    throw new AiTimeoutException(detail: 'No answer within '.config('studymate.ai.timeout').' s.', previous: $e);
                }

                if ($attempt < $attempts) {
                    $this->backoff($attempt);

                    continue;
                }

                throw new AiUnavailableException(detail: 'Could not connect to the Gemini API.', previous: $e);
            }

            if ($response->successful()) {
                return $this->parse((array) $response->json(), $model);
            }

            if (in_array($response->status(), self::RETRYABLE, true) && $attempt < $attempts) {
                $this->backoff($attempt, $this->retryAfterSeconds($response));

                continue;
            }

            throw $this->errorFor($response);
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function body(AiRequest $request): array
    {
        return [
            'systemInstruction' => ['parts' => [['text' => $request->system]]],
            'contents' => [
                ['role' => 'user', 'parts' => [['text' => $request->prompt]]],
            ],
            'generationConfig' => array_filter([
                'responseMimeType' => 'application/json',
                'responseJsonSchema' => $request->schema,
                'temperature' => $request->temperature,
                'maxOutputTokens' => $request->maxOutputTokens,
            ], fn ($value) => $value !== null),
        ];
    }

    /**
     * @param  array<string, mixed>  $json
     */
    private function parse(array $json, string $model): AiResponse
    {
        $blockReason = data_get($json, 'promptFeedback.blockReason');
        if (is_string($blockReason) && $blockReason !== '') {
            throw new AiSafetyBlockedException(detail: 'Prompt blocked: '.$blockReason);
        }

        $candidate = data_get($json, 'candidates.0');
        if (! is_array($candidate)) {
            throw new AiMalformedOutputException(detail: 'The answer contained no candidates.');
        }

        $finishReason = is_string($candidate['finishReason'] ?? null) ? $candidate['finishReason'] : null;

        if ($finishReason === 'LANGUAGE') {
            throw new AiSafetyBlockedException(
                'The AI does not support the language of this material yet.',
                'Finish reason: LANGUAGE',
            );
        }

        if ($finishReason !== null && in_array($finishReason, self::BLOCKED, true)) {
            throw new AiSafetyBlockedException(detail: 'Finish reason: '.$finishReason);
        }

        $text = collect(data_get($candidate, 'content.parts', []))
            ->filter(fn ($part) => is_array($part) && ! ($part['thought'] ?? false) && is_string($part['text'] ?? null))
            ->map(fn (array $part) => $part['text'])
            ->implode('');

        if ($finishReason === 'MAX_TOKENS') {
            throw new AiMalformedOutputException(detail: 'The answer was cut off at the output token limit (AI_MAX_OUTPUT_TOKENS).');
        }

        $data = $this->decode($text);

        $usage = (array) data_get($json, 'usageMetadata', []);
        $completion = isset($usage['candidatesTokenCount']) || isset($usage['thoughtsTokenCount'])
            ? (int) ($usage['candidatesTokenCount'] ?? 0) + (int) ($usage['thoughtsTokenCount'] ?? 0)
            : null;

        return new AiResponse(
            data: $data,
            model: is_string($json['modelVersion'] ?? null) && $json['modelVersion'] !== '' ? $json['modelVersion'] : $model,
            promptTokens: isset($usage['promptTokenCount']) ? (int) $usage['promptTokenCount'] : null,
            completionTokens: $completion,
            totalTokens: isset($usage['totalTokenCount']) ? (int) $usage['totalTokenCount'] : null,
            finishReason: $finishReason,
        );
    }

    /**
     * @return array<mixed>
     */
    private function decode(string $text): array
    {
        $text = trim($text);

        // JSON mode should never add code fences, but be tolerant if it does.
        if (str_starts_with($text, '```')) {
            $text = trim((string) preg_replace('/^```(?:json)?\s*|\s*```$/i', '', $text));
        }

        if ($text === '') {
            throw new AiMalformedOutputException(detail: 'The answer was empty.');
        }

        $data = json_decode($text, true);

        if (! is_array($data)) {
            throw new AiMalformedOutputException(detail: 'The answer was not valid JSON ('.json_last_error_msg().').');
        }

        return $data;
    }

    private function errorFor(Response $response): AiException
    {
        $status = $response->status();
        $errorStatus = (string) $response->json('error.status', '');
        $message = mb_substr((string) $response->json('error.message', ''), 0, 200);
        $detail = trim("HTTP {$status} {$errorStatus}: {$message}");

        return match (true) {
            $status === 429 => new AiQuotaExhaustedException(detail: $detail),
            $status === 401, $status === 403 => AiUnavailableException::authFailed($detail),
            $status === 400 && (str_contains($message, 'API key') || str_contains($message, 'API_KEY')) => AiUnavailableException::authFailed($detail),
            $status === 404 => AiUnavailableException::modelNotFound($detail),
            $status === 408, $status === 504 => new AiTimeoutException(detail: $detail),
            $status >= 500 => new AiUnavailableException(detail: $detail),
            default => AiUnavailableException::badRequest($detail),
        };
    }

    /**
     * Exponential backoff: base, 2x base, 4x base ... (max 8 s), or the
     * provider's own Retry-After when it is short.
     */
    private function backoff(int $attempt, ?int $retryAfterSeconds = null): void
    {
        $base = max(0, (int) config('studymate.ai.retry_base_ms', 1000));
        $ms = min(8000, $base * (2 ** ($attempt - 1)));

        if ($retryAfterSeconds !== null && $retryAfterSeconds > 0 && $retryAfterSeconds <= 10) {
            $ms = max($ms, $retryAfterSeconds * 1000);
        }

        Sleep::for($ms)->milliseconds();
    }

    private function retryAfterSeconds(Response $response): ?int
    {
        $header = $response->header('Retry-After');
        if (is_numeric($header)) {
            return (int) $header;
        }

        // google.rpc.RetryInfo: {"@type": ".../RetryInfo", "retryDelay": "12s"}
        foreach ((array) $response->json('error.details', []) as $detail) {
            $delay = is_array($detail) ? ($detail['retryDelay'] ?? null) : null;
            if (is_string($delay) && preg_match('/^(\d+)(?:\.\d+)?s$/', $delay, $m)) {
                return (int) $m[1];
            }
        }

        return null;
    }

    private function isTimeout(ConnectionException $e): bool
    {
        $message = strtolower($e->getMessage());

        return str_contains($message, 'timed out') || str_contains($message, 'curl error 28') || str_contains($message, 'timeout');
    }

    private function apiKey(): ?string
    {
        $key = trim((string) config('services.gemini.api_key'));

        return $key !== '' ? $key : null;
    }
}
