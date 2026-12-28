<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Quizzes\ListAttemptsRequest;
use App\Http\Requests\Quizzes\SubmitAttemptRequest;
use App\Http\Resources\QuizAttemptResource;
use App\Http\Resources\QuizResultResource;
use App\Models\Quiz;
use App\Models\QuizAttempt;
use App\Services\Quizzes\AttemptService;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;

/**
 * Submitting quiz attempts and reading the results. Ownership: QuizPolicy and
 * QuizAttemptPolicy on the routes (404 for anyone else).
 */
class AttemptController extends Controller
{
    public function __construct(private readonly AttemptService $attempts) {}

    /**
     * 201 for a new attempt, 200 when this client_uuid was submitted before.
     */
    public function store(SubmitAttemptRequest $request, Quiz $quiz): JsonResponse
    {
        $outcome = $this->attempts->submit(
            $request->user(),
            $quiz,
            $request->clientUuid(),
            $request->answers(),
            $request->startedAt(),
            $request->timeSpentSeconds(),
        );

        return ApiResponse::success(
            $this->payload($outcome['attempt']),
            $outcome['created'] ? 'Quiz submitted.' : 'This attempt was already submitted.',
            $outcome['created'] ? 201 : 200,
        );
    }

    public function index(ListAttemptsRequest $request): JsonResponse
    {
        return ApiResponse::paginated(
            $this->attempts->paginate($request->user(), null, $request->perPage()),
            QuizAttemptResource::class,
        );
    }

    public function forQuiz(ListAttemptsRequest $request, Quiz $quiz): JsonResponse
    {
        return ApiResponse::paginated(
            $this->attempts->paginate($request->user(), $quiz, $request->perPage()),
            QuizAttemptResource::class,
        );
    }

    public function show(QuizAttempt $attempt): JsonResponse
    {
        return ApiResponse::success($this->payload($attempt));
    }

    /**
     * @return array{attempt: QuizResultResource}
     */
    private function payload(QuizAttempt $attempt): array
    {
        return ['attempt' => new QuizResultResource($this->attempts->result($attempt))];
    }
}
