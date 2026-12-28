<?php

use App\Http\Controllers\Api\V1\AiController;
use App\Http\Controllers\Api\V1\AttemptController;
use App\Http\Controllers\Api\V1\AuthController;
use App\Http\Controllers\Api\V1\MaterialController;
use App\Http\Controllers\Api\V1\MeController;
use App\Http\Controllers\Api\V1\QuizController;
use App\Http\Controllers\Api\V1\StudyAiController;
use App\Http\Controllers\Api\V1\SubjectController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| REST API (consumed by the Android app)
|--------------------------------------------------------------------------
|
| Every route here is prefixed with /api (by the framework) and versioned
| under /v1. Authentication: Sanctum personal access tokens only
| (Authorization: Bearer <token>). The contract is docs/API_CONTRACT.md -
| update it whenever a route changes.
|
*/

Route::prefix('v1')->name('api.v1.')->middleware('throttle:api')->group(function () {

    Route::prefix('auth')->name('auth.')->group(function () {
        Route::post('register', [AuthController::class, 'register'])
            ->middleware('throttle:register')
            ->name('register');

        Route::post('login', [AuthController::class, 'login'])
            ->middleware('throttle:login')
            ->name('login');

        Route::post('logout', [AuthController::class, 'logout'])
            ->middleware(['auth:sanctum', 'active'])
            ->name('logout');

        Route::post('logout-all', [AuthController::class, 'logoutAll'])
            ->middleware(['auth:sanctum', 'active'])
            ->name('logout-all');
    });

    Route::middleware(['auth:sanctum', 'active'])->group(function () {
        Route::get('me', [MeController::class, 'show'])->name('me');
        Route::patch('me', [MeController::class, 'update'])->name('me.update');
        Route::patch('me/password', [MeController::class, 'password'])
            ->middleware('throttle:password')
            ->name('me.password');

        Route::get('subjects', SubjectController::class)->name('subjects.index');

        // Study materials. {material} routes are owner-only (MaterialPolicy,
        // 404 for anyone else).
        Route::prefix('materials')->name('materials.')->controller(MaterialController::class)->group(function () {
            Route::get('/', 'index')->name('index');
            Route::post('/', 'store')->middleware('throttle:uploads')->name('store');

            Route::whereNumber('material')->group(function () {
                Route::get('{material}', 'show')->can('view', 'material')->name('show');
                Route::get('{material}/text', 'text')->can('view', 'material')->name('text');
                Route::get('{material}/download', 'download')->can('download', 'material')->name('download');
                Route::patch('{material}', 'update')->can('update', 'material')->name('update');
                Route::delete('{material}', 'destroy')->can('delete', 'material')->name('destroy');
            });
        });

        // AI Study Lab (Milestone 3). Generating: route limiter "ai", plus the
        // daily quota and cooldown in AiQuota.
        Route::prefix('materials')->name('materials.')->controller(StudyAiController::class)
            ->whereNumber('material')->group(function () {
                Route::get('{material}/summary', 'summary')->can('view', 'material')->name('summary');
                Route::post('{material}/summary', 'generateSummary')->can('update', 'material')->middleware('throttle:ai')->name('summary.generate');
                Route::get('{material}/flashcards', 'flashcards')->can('view', 'material')->name('flashcards');
                Route::post('{material}/flashcards', 'generateFlashcards')->can('update', 'material')->middleware('throttle:ai')->name('flashcards.generate');
                Route::get('{material}/topics', 'topics')->can('view', 'material')->name('topics');
            });

        // Quizzes and attempts (Milestone 4). Correct answers are only in
        // attempts.show and the answer to a submission.
        Route::post('materials/{material}/quizzes', [QuizController::class, 'store'])
            ->whereNumber('material')->can('update', 'material')->middleware('throttle:ai')->name('materials.quizzes.generate');

        Route::prefix('quizzes')->name('quizzes.')->whereNumber('quiz')->group(function () {
            Route::get('/', [QuizController::class, 'index'])->name('index');
            Route::get('{quiz}', [QuizController::class, 'show'])->can('view', 'quiz')->name('show');
            Route::delete('{quiz}', [QuizController::class, 'destroy'])->can('delete', 'quiz')->name('destroy');
            Route::post('{quiz}/retry', [QuizController::class, 'retry'])->can('update', 'quiz')->middleware('throttle:ai')->name('retry');
            Route::get('{quiz}/attempts', [AttemptController::class, 'forQuiz'])->can('view', 'quiz')->name('attempts');
            Route::post('{quiz}/attempts', [AttemptController::class, 'store'])->can('attempt', 'quiz')->middleware('throttle:quiz-submit')->name('attempts.store');
        });

        Route::get('attempts', [AttemptController::class, 'index'])->name('attempts.index');
        Route::get('attempts/{attempt}', [AttemptController::class, 'show'])
            ->whereNumber('attempt')->can('view', 'attempt')->name('attempts.show');

        Route::prefix('ai')->name('ai.')->controller(AiController::class)->group(function () {
            Route::post('report', 'report')->middleware('throttle:ai-report')->name('report');
            Route::get('usage', 'usage')->name('usage');
        });
    });
});
