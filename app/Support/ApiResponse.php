<?php

namespace App\Support;

use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\JsonResource;
use stdClass;

/**
 * Builds the single JSON envelope every /api/* response uses:
 *
 *   { "success": bool, "data": {}, "message": "", "errors": {} }
 *
 * All four keys are always present. `data` and `errors` are always JSON
 * objects (never arrays or null) so mobile clients can parse them with one
 * fixed model.
 */
final class ApiResponse
{
    /**
     * @param  array<string, mixed>|\JsonSerializable|null  $data
     * @param  array<string, string>  $headers
     */
    public static function success(
        array|\JsonSerializable|null $data = null,
        string $message = '',
        int $status = 200,
        array $headers = [],
    ): JsonResponse {
        return self::make(true, $data, $message, [], $status, $headers);
    }

    /**
     * A page of a list: data = { items: [...], meta: { current_page, per_page, total, last_page } }.
     *
     * @param  LengthAwarePaginator<int, mixed>  $paginator
     * @param  class-string<JsonResource>  $resource
     */
    public static function paginated(LengthAwarePaginator $paginator, string $resource, string $message = ''): JsonResponse
    {
        return self::success([
            'items' => $resource::collection($paginator->getCollection()),
            'meta' => [
                'current_page' => $paginator->currentPage(),
                'per_page' => $paginator->perPage(),
                'total' => $paginator->total(),
                'last_page' => $paginator->lastPage(),
            ],
        ], $message);
    }

    /**
     * @param  array<string, array<int, string>|string>  $errors  Field => messages
     * @param  array<string, string>  $headers
     * @param  array<string, mixed>  $extra  Additional top-level keys (debug info only)
     */
    public static function error(
        string $message,
        int $status,
        array $errors = [],
        array $headers = [],
        array $extra = [],
    ): JsonResponse {
        return self::make(false, null, $message, $errors, $status, $headers, $extra);
    }

    /**
     * An error that still carries data, e.g. a failed AI generation with its
     * status object: { success: false, data: {...}, message, errors: {} }.
     *
     * @param  array<string, mixed>  $data
     * @param  array<string, string>  $headers
     */
    public static function failure(string $message, int $status, array $data = [], array $headers = []): JsonResponse
    {
        return self::make(false, $data, $message, [], $status, $headers);
    }

    /**
     * @param  array<string, mixed>|\JsonSerializable|null  $data
     * @param  array<string, mixed>  $errors
     * @param  array<string, string>  $headers
     * @param  array<string, mixed>  $extra
     */
    private static function make(
        bool $success,
        array|\JsonSerializable|null $data,
        string $message,
        array $errors,
        int $status,
        array $headers,
        array $extra = [],
    ): JsonResponse {
        $payload = [
            'success' => $success,
            'data' => self::object($data),
            'message' => $message,
            'errors' => self::object($errors),
        ] + $extra;

        return new JsonResponse($payload, $status, $headers, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }

    /**
     * Empty arrays would encode as [] - force {} instead.
     *
     * @param  array<string, mixed>|\JsonSerializable|null  $value
     * @return array<string, mixed>|\JsonSerializable|stdClass
     */
    private static function object(array|\JsonSerializable|null $value): array|\JsonSerializable|stdClass
    {
        if ($value === null || $value === []) {
            return new stdClass;
        }

        return $value;
    }
}
