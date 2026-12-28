<?php

namespace App\Http\Controllers\Web\Admin;

use App\Http\Controllers\Controller;
use App\Services\Admin\AdminOverviewService;
use Illuminate\View\View;

class DashboardController extends Controller
{
    public function __invoke(AdminOverviewService $overview): View
    {
        return view('admin.dashboard', [
            'overview' => $overview->overview(),
        ]);
    }
}
