<?php

use App\Http\Controllers\Web\Admin\DashboardController as AdminDashboardController;
use App\Http\Controllers\Web\Auth\LoginController;
use App\Http\Controllers\Web\Auth\RegisterController;
use App\Http\Controllers\Web\DashboardController;
use App\Http\Controllers\Web\MaterialController;
use App\Http\Controllers\Web\ProfileController;
use App\Http\Controllers\Web\QuizController;
use App\Http\Controllers\Web\StudyAiController;
use App\Http\Controllers\Web\StudyLabController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Website (session authentication)
|--------------------------------------------------------------------------
*/

Route::view('/', 'landing')->name('home');

Route::middleware('guest')->group(function () {
    Route::get('register', [RegisterController::class, 'create'])->name('register');
    Route::post('register', [RegisterController::class, 'store'])->middleware('throttle:register');

    Route::get('login', [LoginController::class, 'create'])->name('login');
    Route::post('login', [LoginController::class, 'store'])->middleware('throttle:login');
});

Route::middleware(['auth', 'active'])->group(function () {
    Route::post('logout', [LoginController::class, 'destroy'])->name('logout');

    Route::get('dashboard', DashboardController::class)->name('dashboard');

    Route::prefix('profile')->name('profile.')->controller(ProfileController::class)->group(function () {
        Route::get('/', 'edit')->name('edit');
        Route::patch('/', 'update')->name('update');
        Route::put('password', 'password')->middleware('throttle:password')->name('password');
        Route::post('logout-all', 'logoutAll')->name('logout-all');
    });

    // Study materials. {material} routes are owner-only (MaterialPolicy,
    // 404 for anyone else).
    Route::prefix('materials')->name('materials.')->controller(MaterialController::class)->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('create', 'create')->name('create');
        Route::post('/', 'store')->middleware('throttle:uploads')->name('store');
        Route::get('statuses', 'statuses')->name('statuses');

        Route::whereNumber('material')->group(function () {
            Route::get('{material}', 'show')->can('view', 'material')->name('show');
            Route::get('{material}/text', 'text')->can('view', 'material')->name('text');
            Route::get('{material}/download', 'download')->can('download', 'material')->name('download');
            Route::patch('{material}', 'update')->can('update', 'material')->name('update');
            Route::delete('{material}', 'destroy')->can('delete', 'material')->name('destroy');
        });
    });

    // AI Study Lab (Milestone 3): generate from a material, poll status, report output.
    Route::prefix('materials')->name('materials.')->controller(StudyAiController::class)
        ->whereNumber('material')->group(function () {
            Route::post('{material}/summary', 'summary')->can('update', 'material')->middleware('throttle:ai')->name('summary.generate');
            Route::post('{material}/flashcards', 'flashcards')->can('update', 'material')->middleware('throttle:ai')->name('flashcards.generate');
            Route::get('{material}/ai-status', 'statuses')->can('view', 'material')->name('ai-status');
        });

    Route::post('ai/reports', [StudyAiController::class, 'report'])->middleware('throttle:ai-report')->name('ai.report');
    Route::get('study-lab', StudyLabController::class)->name('study-lab');

    // Quizzes (Milestone 4). {quiz} and {attempt} are owner-only (404 for anyone else).
    Route::controller(QuizController::class)->name('quizzes.')
        ->whereNumber(['material', 'quiz', 'attempt'])->group(function () {
            Route::post('materials/{material}/quizzes', 'store')->can('update', 'material')->middleware('throttle:ai')->name('generate');
            Route::get('quizzes', 'index')->name('index');
            Route::get('quizzes/statuses', 'statuses')->name('statuses');
            Route::get('quizzes/{quiz}', 'show')->can('view', 'quiz')->name('show');
            Route::delete('quizzes/{quiz}', 'destroy')->can('delete', 'quiz')->name('destroy');
            Route::post('quizzes/{quiz}/retry', 'retry')->can('update', 'quiz')->middleware('throttle:ai')->name('retry');
            Route::post('quizzes/{quiz}/attempts', 'submit')->can('attempt', 'quiz')->middleware('throttle:quiz-submit')->name('submit');
            Route::get('attempts/{attempt}', 'result')->can('view', 'attempt')->name('result');
        });

    Route::prefix('admin')->name('admin.')->middleware('role:admin')->group(function () {
        Route::get('/', AdminDashboardController::class)->name('dashboard');
    });
});
