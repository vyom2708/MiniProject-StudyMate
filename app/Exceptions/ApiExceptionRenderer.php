<?php

namespace App\Exceptions;

use App\Support\ApiResponse;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Throwable;

/**
 * Renders every exception raised under /api/* as the standard JSON envelope.
 * Web requests are left to Laravel's default HTML handling (returns null).
 *
 * Laravel has already converted ModelNotFoundException -> 404 and
 * AuthorizationException -> 403 HttpExceptions before this runs.
 */
final class ApiExceptionRenderer
{
    public function __invoke(Throwable $e, Request $request): ?JsonResponse
    {
        if (! $request->is('api/*')) {
            return null;
        }

        return match (true) {
            $e instanceof ValidationException => ApiResponse::error(
                'The given data was invalid.',
                422,
                $e->errors(),
            ),
            $e instanceof AuthenticationException => ApiResponse::error('Unauthenticated.', 401),
            $e instanceof HttpExceptionInterface => $this->renderHttpException($e),
            default => $this->renderServerError($e),
        };
    }

    private function renderHttpException(HttpExceptionInterface $e): JsonResponse
    {
        $status = $e->getStatusCode();

        $previous = $e instanceof Throwable ? $e->getPrevious() : null;

        $message = match ($status) {
            // Never leak model class names / route paths from the default messages.
            // A resource owned by someone else (policy denyAsNotFound) gets
            // exactly the same answer as one that does not exist.
            404 => $previous instanceof ModelNotFoundException || $previous instanceof AuthorizationException
                ? 'Resource not found.'
                : 'Endpoint not found.',
            405 => 'Method not allowed.',
            413 => 'The upload is too large.',
            429 => 'Too many requests. Please slow down and try again later.',
            default => ($e instanceof Throwable ? $e->getMessage() : '')
                ?: (Response::$statusTexts[$status] ?? 'Error'),
        };

        return ApiResponse::error($message, $status, headers: $e->getHeaders());
    }

    private function renderServerError(Throwable $e): JsonResponse
    {
        $debug = config('app.debug') ? [
            'debug' => [
                'exception' => $e::class,
                'message' => $e->getMessage(),
                'file' => $e->getFile(),
                'line' => $e->getLine(),
            ],
        ] : [];

        return ApiResponse::error('Server error. Please try again later.', 500, extra: $debug);
    }
}
