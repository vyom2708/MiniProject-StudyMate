<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Services\Ai\AiQuota;
use App\Services\Ai\StudyLabService;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Study Lab: every summary and flashcard set the student has generated.
 */
class StudyLabController extends Controller
{
    public function __invoke(Request $request, StudyLabService $lab, AiQuota $quota): View
    {
        return view('study-lab.index', $lab->overviewFor($request->user()) + [
            'quota' => $quota->summary($request->user()),
        ]);
    }
}
