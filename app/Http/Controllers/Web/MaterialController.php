<?php

namespace App\Http\Controllers\Web;

use App\Enums\MaterialStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Materials\ListMaterialsRequest;
use App\Http\Requests\Materials\StoreMaterialRequest;
use App\Http\Requests\Materials\UpdateMaterialRequest;
use App\Models\Material;
use App\Services\Ai\AiGenerationService;
use App\Services\Ai\AiQuota;
use App\Services\Ai\MaterialInput;
use App\Services\Materials\MaterialService;
use App\Services\Quizzes\QuizService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Website pages for study materials. Same Form Requests, Service and
 * Policy as the API; only the responses differ (views and redirects).
 */
class MaterialController extends Controller
{
    public function __construct(private readonly MaterialService $materials) {}

    public function index(ListMaterialsRequest $request): View
    {
        $user = $request->user();

        return view('materials.index', [
            'materials' => $this->materials->paginate($user, $request->filters(), 12),
            'filters' => $request->filters(),
            'subjects' => $this->materials->subjects($user),
            'statuses' => MaterialStatus::cases(),
        ]);
    }

    public function create(Request $request): View
    {
        return view('materials.create', [
            'subjects' => $this->materials->subjects($request->user()),
            'limits' => config('studymate.materials'),
            'limitReached' => $this->materials->hasReachedLimit($request->user()),
        ]);
    }

    /**
     * Works as a normal form post (redirect) and for the upload page's
     * progress-bar XHR (JSON with the URL to go to next).
     */
    public function store(StoreMaterialRequest $request): RedirectResponse|JsonResponse
    {
        $material = $request->isUpload()
            ? $this->materials->createFromUpload($request->user(), $request->file('file'), $request->validated('title'), $request->validated('subject'))
            : $this->materials->createFromText($request->user(), $request->validated('text'), $request->validated('title'), $request->validated('subject'));

        $message = match ($material->status) {
            MaterialStatus::Ready => 'Material added and ready to study.',
            MaterialStatus::Failed => 'Material saved, but its text could not be extracted.',
            default => 'Material added. Extracting text...',
        };
        $type = $material->status === MaterialStatus::Failed ? 'error' : 'success';

        session()->flash('toast', ['type' => $type, 'message' => $message]);
        $url = route('materials.show', $material);

        return $request->wantsJson()
            ? response()->json(['redirect' => $url])
            : redirect($url);
    }

    /** Tabs of the material page (?tab=...). */
    private const TABS = ['overview', 'summary', 'key-points', 'flashcards', 'quiz'];

    public function show(Request $request, Material $material, AiGenerationService $ai, AiQuota $quota, QuizService $quizzes): View
    {
        $tab = in_array($request->query('tab'), self::TABS, true) ? $request->query('tab') : 'overview';

        return view('materials.show', [
            'material' => $material,
            'tab' => $tab,
            'preview' => $this->materials->preview($material, 3000),
            'subjects' => $this->materials->subjects($request->user()),
            'fileExists' => $this->materials->fileExists($material),
            'quota' => $quota->summary($request->user()),
            'aiInput' => $material->status === MaterialStatus::Ready ? MaterialInput::fromMaterial($material) : null,
            'flashcardLimits' => config('studymate.ai.flashcards'),
            'quizzes' => $quizzes->forMaterial($material),
            'quizLimits' => config('studymate.quiz'),
        ] + $ai->contentFor($material));
    }

    public function text(Material $material): View
    {
        abort_unless($material->status === MaterialStatus::Ready, 404);

        return view('materials.text', ['material' => $material]);
    }

    public function update(UpdateMaterialRequest $request, Material $material): RedirectResponse
    {
        $this->materials->update($material, $request->validated());

        return redirect()->route('materials.show', $material)
            ->with('toast', ['type' => 'success', 'message' => 'Material updated.']);
    }

    public function destroy(Material $material): RedirectResponse
    {
        $title = $material->title;
        $this->materials->delete($material);

        return redirect()->route('materials.index')
            ->with('toast', ['type' => 'success', 'message' => '"'.$title.'" was deleted.']);
    }

    public function download(Material $material): StreamedResponse
    {
        abort_unless($this->materials->fileExists($material), 404);

        return $this->materials->download($material);
    }

    /**
     * Polled by the website while materials are still being processed.
     */
    public function statuses(Request $request): JsonResponse
    {
        $ids = array_values(array_filter(array_map('intval', (array) $request->query('ids', []))));

        return response()->json(['statuses' => $this->materials->statuses($request->user(), $ids)]);
    }
}
