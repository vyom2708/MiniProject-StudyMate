<?php

namespace Tests\Concerns;

use GuzzleHttp\Promise\PromiseInterface;
use Illuminate\Http\Client\Request;
use Illuminate\Http\Client\ResponseSequence;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Sleep;

/**
 * Helpers to fake the Gemini API (Http::fake). Tests never call the real API.
 */
trait FakesGemini
{
    protected const GEMINI_URL = 'generativelanguage.googleapis.com/*';

    /**
     * Configure AI for tests: fake key + model, no cooldown, no real sleeping.
     */
    protected function configureAi(array $overrides = []): void
    {
        config(array_merge([
            'services.gemini.api_key' => 'test-secret-key',
            'services.gemini.model' => 'test-model',
            'studymate.ai.cooldown_seconds' => 0,
            'studymate.ai.retry_base_ms' => 0,
            'studymate.ai.daily_requests_per_user' => 40,
            'studymate.ai.daily_requests_global' => null,
        ], $overrides));

        Sleep::fake();
        Http::preventStrayRequests();
    }

    /**
     * A successful generateContent response whose text is $payload as JSON.
     *
     * @param  array<mixed>|string  $payload
     */
    protected function geminiOk(array|string $payload, string $finishReason = 'STOP'): PromiseInterface
    {
        return Http::response([
            'candidates' => [[
                'content' => ['role' => 'model', 'parts' => [['text' => is_string($payload) ? $payload : json_encode($payload)]]],
                'finishReason' => $finishReason,
            ]],
            'usageMetadata' => ['promptTokenCount' => 1200, 'candidatesTokenCount' => 300, 'totalTokenCount' => 1500],
            'modelVersion' => 'test-model-001',
        ]);
    }

    protected function geminiError(int $status, string $errorStatus, string $message = 'error'): PromiseInterface
    {
        return Http::response(['error' => ['code' => $status, 'message' => $message, 'status' => $errorStatus]], $status);
    }

    /**
     * Fake Gemini with responses returned in order.
     */
    protected function fakeGemini(PromiseInterface ...$responses): ResponseSequence
    {
        $sequence = Http::sequence();
        foreach ($responses as $response) {
            $sequence->pushResponse($response);
        }

        Http::fake([self::GEMINI_URL => $sequence]);

        return $sequence;
    }

    /**
     * @return array<string, mixed>
     */
    protected function summaryPayload(string $marker = 'Plants turn light into chemical energy.'): array
    {
        return [
            'summary_paragraphs' => [$marker, 'Chlorophyll in the chloroplasts absorbs the light.'],
            'key_points' => ['Photosynthesis happens in chloroplasts.', 'It produces glucose and oxygen.', 'Light energy is required.'],
            'key_terms' => [['term' => 'Chlorophyll', 'definition' => 'The green pigment that absorbs light.']],
            'topics' => ['Photosynthesis basics', 'Chloroplast structure', 'Light reactions'],
        ];
    }

    /**
     * @param  list<string>  $topics
     * @return array<string, mixed>
     */
    protected function flashcardsPayload(int $count, array $topics = ['Photosynthesis basics'], string $prefix = 'Question'): array
    {
        return ['flashcards' => array_map(fn (int $i) => [
            'front' => "{$prefix} {$i}: what does step {$i} produce?",
            'back' => "Answer {$i}.",
            'topic' => $topics[$i % max(1, count($topics))] ?? 'Unknown',
        ], range(1, $count))];
    }

    /**
     * @param  list<string>  $topics
     * @return array<string, mixed>
     */
    protected function topicsPayload(array $topics = ['Photosynthesis basics', 'Chloroplast structure', 'Light reactions']): array
    {
        return ['topics' => $topics];
    }

    /**
     * Valid questions; option 0 ("Right i") is always the correct one.
     *
     * @param  list<string>  $topics
     * @return array<string, mixed>
     */
    protected function quizPayload(int $count, array $topics = ['Photosynthesis basics'], string $difficulty = 'medium', string $prefix = 'Question'): array
    {
        return ['questions' => array_map(fn (int $i) => [
            'text' => "{$prefix} {$i}: which statement is true?",
            'options' => ["Right {$i}", "Wrong {$i} a", "Wrong {$i} b", "Wrong {$i} c"],
            'correct_index' => 0,
            'explanation' => "SECRET-EXPLANATION {$i}",
            'difficulty' => $difficulty,
            'topic' => $topics[$i % count($topics)],
        ], range(1, $count))];
    }

    /**
     * Decoded JSON body of the n-th (0-based) request sent to Gemini.
     *
     * @return array<string, mixed>
     */
    protected function sentGeminiBody(int $index = 0): array
    {
        $requests = Http::recorded(fn (Request $request) => str_contains($request->url(), 'generativelanguage.googleapis.com'))->values();

        return json_decode($requests[$index][0]->body(), true);
    }
}
