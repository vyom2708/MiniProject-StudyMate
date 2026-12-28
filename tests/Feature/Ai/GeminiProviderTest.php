<?php

namespace Tests\Feature\Ai;

use App\Exceptions\Ai\AiMalformedOutputException;
use App\Exceptions\Ai\AiQuotaExhaustedException;
use App\Exceptions\Ai\AiSafetyBlockedException;
use App\Exceptions\Ai\AiTimeoutException;
use App\Exceptions\Ai\AiUnavailableException;
use App\Services\Ai\AiRequest;
use App\Services\Ai\GeminiProvider;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Sleep;
use Tests\Concerns\FakesGemini;
use Tests\TestCase;

/**
 * GeminiProvider against a faked Gemini API: request format, parsing,
 * retries with backoff, and every failure mode.
 */
class GeminiProviderTest extends TestCase
{
    use FakesGemini;

    protected function setUp(): void
    {
        parent::setUp();
        $this->configureAi(['studymate.ai.retries' => 2, 'studymate.ai.retry_base_ms' => 1000]);
    }

    private function provider(): GeminiProvider
    {
        return app(GeminiProvider::class);
    }

    private function request(): AiRequest
    {
        return new AiRequest('System rules', 'User prompt', ['type' => 'object', 'properties' => ['ok' => ['type' => 'boolean']]], 2048, 0.3);
    }

    public function test_sends_a_structured_output_request_with_the_key_in_a_header(): void
    {
        $this->fakeGemini($this->geminiOk(['ok' => true]));

        $response = $this->provider()->generateJson($this->request());

        $this->assertSame(['ok' => true], $response->data);
        $this->assertSame('test-model-001', $response->model);
        $this->assertSame(1200, $response->promptTokens);
        $this->assertSame(300, $response->completionTokens);
        $this->assertSame(1500, $response->totalTokens);

        Http::assertSent(function (Request $request) {
            $body = json_decode($request->body(), true);

            return $request->method() === 'POST'
                && $request->url() === 'https://generativelanguage.googleapis.com/v1beta/models/test-model:generateContent'
                && $request->header('x-goog-api-key') === ['test-secret-key']
                && ! str_contains($request->url(), 'test-secret-key')
                && $body['systemInstruction']['parts'][0]['text'] === 'System rules'
                && $body['contents'][0]['role'] === 'user'
                && $body['contents'][0]['parts'][0]['text'] === 'User prompt'
                && $body['generationConfig']['responseMimeType'] === 'application/json'
                && $body['generationConfig']['responseJsonSchema']['type'] === 'object'
                && $body['generationConfig']['maxOutputTokens'] === 2048;
        });
    }

    public function test_the_model_comes_from_config_only(): void
    {
        config(['services.gemini.model' => 'another-model']);
        $this->fakeGemini($this->geminiOk(['ok' => true]));

        $this->provider()->generateJson($this->request());

        Http::assertSent(fn (Request $request) => str_contains($request->url(), '/models/another-model:generateContent'));
    }

    public function test_not_configured_without_key_or_model(): void
    {
        config(['services.gemini.model' => null]);
        Http::fake();

        try {
            $this->provider()->generateJson($this->request());
            $this->fail('Expected exception');
        } catch (AiUnavailableException $e) {
            $this->assertSame('not_configured', $e->errorCode());
        }

        Http::assertNothingSent();
    }

    public function test_retries_server_errors_with_exponential_backoff(): void
    {
        $this->fakeGemini(
            $this->geminiError(503, 'UNAVAILABLE'),
            $this->geminiError(500, 'INTERNAL'),
            $this->geminiOk(['ok' => true]),
        );

        $this->assertSame(['ok' => true], $this->provider()->generateJson($this->request())->data);

        Http::assertSentCount(3);
        Sleep::assertSequence([Sleep::for(1000)->milliseconds(), Sleep::for(2000)->milliseconds()]);
    }

    public function test_quota_exhausted_after_retries(): void
    {
        $this->fakeGemini(
            $this->geminiError(429, 'RESOURCE_EXHAUSTED', 'Quota exceeded'),
            $this->geminiError(429, 'RESOURCE_EXHAUSTED', 'Quota exceeded'),
            $this->geminiError(429, 'RESOURCE_EXHAUSTED', 'Quota exceeded'),
        );

        try {
            $this->provider()->generateJson($this->request());
            $this->fail('Expected exception');
        } catch (AiQuotaExhaustedException $e) {
            $this->assertSame('provider_quota', $e->errorCode());
            $this->assertSame(503, $e->httpStatus());
            $this->assertStringContainsString('RESOURCE_EXHAUSTED', $e->detail());
        }

        Http::assertSentCount(3);
    }

    public function test_timeout_is_not_retried(): void
    {
        $calls = 0;
        Http::fake([self::GEMINI_URL => function () use (&$calls) {
            $calls++;
            throw new ConnectionException('cURL error 28: Operation timed out after 60001 milliseconds');
        }]);

        try {
            $this->provider()->generateJson($this->request());
            $this->fail('Expected exception');
        } catch (AiTimeoutException $e) {
            $this->assertSame('timeout', $e->errorCode());
            $this->assertSame(503, $e->httpStatus());
        }

        $this->assertSame(1, $calls);
    }

    public function test_prompt_blocked_for_safety(): void
    {
        $this->fakeGemini(Http::response(['promptFeedback' => ['blockReason' => 'SAFETY']]));

        $this->expectException(AiSafetyBlockedException::class);
        $this->provider()->generateJson($this->request());
    }

    public function test_answer_blocked_for_safety(): void
    {
        $this->fakeGemini($this->geminiOk('', 'SAFETY'));

        try {
            $this->provider()->generateJson($this->request());
            $this->fail('Expected exception');
        } catch (AiSafetyBlockedException $e) {
            $this->assertSame('safety_block', $e->errorCode());
            $this->assertSame(502, $e->httpStatus());
        }
    }

    public function test_invalid_json_is_malformed(): void
    {
        $this->fakeGemini($this->geminiOk('Sure! Here is your summary: {not json'));

        $this->expectException(AiMalformedOutputException::class);
        $this->provider()->generateJson($this->request());
    }

    public function test_answer_cut_off_at_the_token_limit_is_malformed(): void
    {
        $this->fakeGemini($this->geminiOk('{"ok": tr', 'MAX_TOKENS'));

        $this->expectException(AiMalformedOutputException::class);
        $this->provider()->generateJson($this->request());
    }

    public function test_code_fences_are_tolerated(): void
    {
        $this->fakeGemini($this->geminiOk("```json\n{\"ok\": true}\n```"));

        $this->assertSame(['ok' => true], $this->provider()->generateJson($this->request())->data);
    }

    public function test_rejected_key_and_unknown_model(): void
    {
        $this->fakeGemini(
            $this->geminiError(400, 'INVALID_ARGUMENT', 'API key not valid. Please pass a valid API key.'),
            $this->geminiError(404, 'NOT_FOUND', 'models/test-model is not found'),
        );

        foreach (['provider_auth', 'model_not_found'] as $expected) {
            try {
                $this->provider()->generateJson($this->request());
                $this->fail('Expected exception');
            } catch (AiUnavailableException $e) {
                $this->assertSame($expected, $e->errorCode());
                $this->assertStringNotContainsString('test-secret-key', $e->detail());
            }
        }

        Http::assertSentCount(2); // 4xx are never retried
    }
}
