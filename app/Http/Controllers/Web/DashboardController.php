<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Services\Dashboard\StudentDashboardService;
use App\Services\Materials\MaterialService;
use App\Services\Quizzes\AttemptService;
use Illuminate\Http\Request;
use Illuminate\View\View;

class DashboardController extends Controller
{
    public function __invoke(Request $request, StudentDashboardService $dashboard, MaterialService $materials, AttemptService $attempts): View
    {
        return view('dashboard', [
            'overview' => $dashboard->overviewFor($request->user()),
            'recentMaterials' => $materials->recent($request->user()),
            'recentAttempts' => $attempts->recent($request->user()),
        ]);
    }
}
