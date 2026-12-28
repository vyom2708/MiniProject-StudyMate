<?php

namespace Tests;

use App\Models\User;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Http\UploadedFile;
use Illuminate\Testing\TestResponse;

abstract class TestCase extends BaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        // Views render without a compiled Vite build (CI, fresh clones).
        $this->withoutVite();
    }

    /**
     * Assert the response uses the standard API envelope.
     */
    protected function assertApiEnvelope(TestResponse $response, bool $success): TestResponse
    {
        $response->assertHeader('Content-Type', 'application/json')
            ->assertJsonStructure(['success', 'data', 'message', 'errors'])
            ->assertJsonPath('success', $success);

        // data and errors must be JSON objects, never arrays/null.
        $raw = $response->getContent();
        $this->assertMatchesRegularExpression('/"data":\{/', $raw, 'data must be a JSON object');
        $this->assertMatchesRegularExpression('/"errors":\{/', $raw, 'errors must be a JSON object');

        return $response;
    }

    /**
     * A real uploaded file from tests/Fixtures (its MIME type is sniffed from
     * the bytes, like in production; UploadedFile::fake() would not be).
     */
    protected function fixtureUpload(string $fixture, ?string $clientName = null): UploadedFile
    {
        return $this->uploadFromString((string) file_get_contents(base_path('tests/Fixtures/'.$fixture)), $clientName ?? $fixture);
    }

    /**
     * A real uploaded file with the given content and client file name.
     */
    protected function uploadFromString(string $content, string $clientName): UploadedFile
    {
        $path = tempnam(sys_get_temp_dir(), 'sm-upload-');
        file_put_contents($path, $content);
        $this->beforeApplicationDestroyed(fn () => @unlink($path));

        return new UploadedFile($path, $clientName, null, null, true);
    }

    /**
     * Create a real personal access token and return the Authorization header.
     *
     * @return array<string, string>
     */
    protected function bearerFor(User $user): array
    {
        return ['Authorization' => 'Bearer '.$user->createToken('test-device')->plainTextToken];
    }
}
