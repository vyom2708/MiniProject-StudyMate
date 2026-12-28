<?php

namespace Tests\Unit;

use App\Support\ApiResponse;
use PHPUnit\Framework\TestCase;

class ApiResponseTest extends TestCase
{
    public function test_success_has_all_keys_and_empty_objects(): void
    {
        $response = ApiResponse::success();

        $this->assertSame(200, $response->getStatusCode());
        $this->assertSame('{"success":true,"data":{},"message":"","errors":{}}', $response->getContent());
    }

    public function test_error_carries_status_message_and_field_errors(): void
    {
        $response = ApiResponse::error('Invalid', 422, ['email' => ['Required.']]);

        $this->assertSame(422, $response->getStatusCode());
        $this->assertSame(
            '{"success":false,"data":{},"message":"Invalid","errors":{"email":["Required."]}}',
            $response->getContent(),
        );
    }
}
