<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\AiGenerationStatus;
use App\Exceptions\Ai\AiRequestRejected;
use App\Http\Controllers\Api\V1\Concerns\AnswersAiRequests;
use App\Http\Controllers\Controller;
use App\Http\Requests\Quizzes\GenerateQuizRequest;
use App\Http\Requests\Quizzes\ListQuizzesRequest;
use App\Http\Resources\QuizForAttemptResource;
use App\Http\Resources\QuizResource;
use App\Models\Material;
use App\Models\Quiz;
use App\Services\Quizzes\QuizService;
use App\Support\ApiResponse;
use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Quizzes. Ownership: MaterialPolicy / QuizPolicy on the routes (404 for
 * anyone else). Nothing here ever returns correct answers.
 */
class QuizController extends Controller
{
    use AnswersAiRequests;

    public function __construct(private readonly QuizService $quizzes) {}

    public function index(ListQuizzesRequest $request): JsonResponse
    {
        return ApiResponse::paginated(
            $this->quizzes->paginate($request->user(), $request->filters(), $request->perPage()),
            QuizResource::class,
        );
    }

    public function store(GenerateQuizRequest $request, Material $material): JsonResponse
    {
        return $this->generate(fn () => $this->quizzes->create(
            $request->user(),
            $material,
            $request->questionCount(),
            $request->difficulty(),
            $request->topicId(),
        ));
    }

    public function retry(Request $request, Quiz $quiz): JsonResponse
    {
        return $this->generate(fn () => $this->quizzes->retry($request->user(), $quiz));
    }

    public function show(Quiz $quiz): JsonResponse
    {
        return ApiResponse::success($this->payload($quiz));
    }

    public function destroy(Quiz $quiz): JsonResponse
    {
        $this->quizzes->delete($quiz);

        return ApiResponse::success(message: 'Quiz deleted.');
    }

    /**
     * 201 generated · 202 queued · 409/429/503 refused · 502/503/500 failed.
     *
     * @param  Closure(): Quiz  $start
     */
    private function generate(Closure $start): JsonResponse
    {
        try {
            $quiz = $start();
        } catch (AiRequestRejected $e) {
            return $this->rejected($e);
        }

        return match ($quiz->currentStatus()) {
            AiGenerationStatus::Ready => ApiResponse::success($this->payload($quiz), 'Quiz generated.', 201),
            AiGenerationStatus::Pending, AiGenerationStatus::Generating => ApiResponse::success($this->payload($quiz), 'Quiz generation started.', 202),
            AiGenerationStatus::Failed => ApiResponse::failure(
                (string) $quiz->currentErrorMessage(),
                $this->statusFor($quiz->currentErrorCode()),
                $this->payload($quiz),
            ),
        };
    }

    /**
     * @return array{quiz: QuizForAttemptResource}
     */
    private function payload(Quiz $quiz): array
    {
        return ['quiz' => new QuizForAttemptResource($this->quizzes->detail($quiz))];
    }
}
