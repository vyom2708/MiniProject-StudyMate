<?php

namespace App\Http\Controllers\Web;

use App\Enums\AiGenerationStatus;
use App\Exceptions\Ai\AiRequestRejected;
use App\Http\Controllers\Controller;
use App\Http\Requests\Quizzes\GenerateQuizRequest;
use App\Http\Requests\Quizzes\SubmitAttemptRequest;
use App\Http\Resources\QuizForAttemptResource;
use App\Models\Material;
use App\Models\Quiz;
use App\Models\QuizAttempt;
use App\Services\Quizzes\AttemptService;
use App\Services\Quizzes\QuizService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Quiz pages of the website. Same Form Requests, services and policies as the API.
 */
class QuizController extends Controller
{
    public function __construct(
        private readonly QuizService $quizzes,
        private readonly AttemptService $attempts,
    ) {}

    /**
     * ?tab=quizzes (default) | history
     */
    public function index(Request $request): View
    {
        $tab = $request->query('tab') === 'history' ? 'history' : 'quizzes';
        $user = $request->user();

        return view('quizzes.index', [
            'tab' => $tab,
            'quizzes' => $tab === 'quizzes' ? $this->quizzes->paginate($user, [], 12) : null,
            'attempts' => $tab === 'history' ? $this->attempts->paginate($user, null, 12) : null,
        ]);
    }

    public function store(GenerateQuizRequest $request, Material $material): RedirectResponse
    {
        try {
            $quiz = $this->quizzes->create(
                $request->user(),
                $material,
                $request->questionCount(),
                $request->difficulty(),
                $request->topicId(),
            );
        } catch (AiRequestRejected $e) {
            return $this->toMaterial($material, 'error', $e->getMessage())->withInput();
        }

        return match ($quiz->currentStatus()) {
            AiGenerationStatus::Ready => $this->toQuiz($quiz, 'success', 'Quiz ready.'),
            AiGenerationStatus::Failed => $this->toMaterial($material, 'error', (string) $quiz->currentErrorMessage()),
            default => $this->toMaterial($material, 'info', 'Generating your quiz. This page updates when it is done.'),
        };
    }

    public function retry(Request $request, Quiz $quiz): RedirectResponse
    {
        try {
            $quiz = $this->quizzes->retry($request->user(), $quiz);
        } catch (AiRequestRejected $e) {
            return $this->toQuiz($quiz, 'error', $e->getMessage());
        }

        return match ($quiz->currentStatus()) {
            AiGenerationStatus::Ready => $this->toQuiz($quiz, 'success', 'Quiz ready.'),
            AiGenerationStatus::Failed => $this->toQuiz($quiz, 'error', (string) $quiz->currentErrorMessage()),
            default => $this->toQuiz($quiz, 'info', 'Generating your quiz. This page updates when it is done.'),
        };
    }

    /**
     * Instructions, questions and review (one page). Only the safe question
     * fields of QuizForAttemptResource are printed into it.
     */
    public function show(Request $request, Quiz $quiz): View
    {
        $quiz = $this->quizzes->detail($quiz);

        return view('quizzes.show', [
            'quiz' => $quiz,
            'questions' => (new QuizForAttemptResource($quiz))->questionsForAttempt(),
            'recentAttempts' => $this->attempts->paginate($request->user(), $quiz, 5)->getCollection(),
        ]);
    }

    /**
     * Called with fetch() by the quiz page; answers with the URL to go to.
     */
    public function submit(SubmitAttemptRequest $request, Quiz $quiz): JsonResponse
    {
        $outcome = $this->attempts->submit(
            $request->user(),
            $quiz,
            $request->clientUuid(),
            $request->answers(),
            $request->startedAt(),
            $request->timeSpentSeconds(),
        );

        return response()->json(['redirect' => route('quizzes.result', $outcome['attempt'])], $outcome['created'] ? 201 : 200);
    }

    public function result(QuizAttempt $attempt): View|RedirectResponse
    {
        if (! $attempt->isSubmitted()) {
            return redirect()->route('quizzes.show', $attempt->quiz_id)
                ->with('toast', ['type' => 'info', 'message' => 'The result is available after you submit the quiz.']);
        }

        return view('quizzes.result', ['result' => $this->attempts->result($attempt)]);
    }

    public function destroy(Quiz $quiz): RedirectResponse
    {
        $title = $quiz->title;
        $this->quizzes->delete($quiz);

        return redirect()->route('quizzes.index')
            ->with('toast', ['type' => 'success', 'message' => 'The quiz "'.$title.'" was deleted.']);
    }

    /**
     * Polled while quizzes are being generated.
     */
    public function statuses(Request $request): JsonResponse
    {
        $ids = array_values(array_filter(array_map('intval', (array) $request->query('ids', []))));

        return response()->json(['statuses' => (object) $this->quizzes->statuses($request->user(), $ids)]);
    }

    private function toMaterial(Material $material, string $type, string $message): RedirectResponse
    {
        return redirect()->route('materials.show', ['material' => $material, 'tab' => 'quiz'])
            ->with('toast', ['type' => $type, 'message' => $message]);
    }

    private function toQuiz(Quiz $quiz, string $type, string $message): RedirectResponse
    {
        return redirect()->route('quizzes.show', $quiz)
            ->with('toast', ['type' => $type, 'message' => $message]);
    }
}
