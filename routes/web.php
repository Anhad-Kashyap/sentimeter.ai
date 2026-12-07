<?php

use App\Http\Controllers\Admin\ConversationController as AdminConversationController;
use App\Http\Controllers\Admin\UserController as AdminUserController;
use App\Http\Controllers\Auth\AuthenticatedSessionController;
use App\Http\Controllers\Auth\RegisteredUserController;
use App\Http\Controllers\Chat\ConversationController;
use App\Http\Controllers\Chat\MessageAudioController;
use App\Http\Controllers\Chat\MessageController;
use App\Http\Controllers\Chat\SpeechController;
use App\Http\Controllers\Review\ReviewController;
use App\Http\Controllers\Teacher\AnalysisController;
use App\Http\Controllers\Teacher\DashboardController;
use App\Http\Controllers\Teacher\StudentController;
use Illuminate\Support\Facades\Route;

Route::view('/', 'welcome')->name('home');

/*
|--------------------------------------------------------------------------
| Guest routes
|--------------------------------------------------------------------------
*/

Route::middleware('guest')->group(function (): void {
    Route::get('register', [RegisteredUserController::class, 'create'])->name('register');
    Route::post('register', [RegisteredUserController::class, 'store']);

    Route::get('login', [AuthenticatedSessionController::class, 'create'])->name('login');
    Route::post('login', [AuthenticatedSessionController::class, 'store'])
        ->middleware('throttle:login');
});

Route::post('logout', [AuthenticatedSessionController::class, 'destroy'])
    ->middleware('auth')
    ->name('logout');

/*
|--------------------------------------------------------------------------
| Student chat
|--------------------------------------------------------------------------
*/

Route::middleware('auth')->group(function (): void {
    Route::resource('conversations', ConversationController::class)
        ->parameters(['conversations' => 'conversation'])
        ->only(['index', 'store', 'show'])
        ->names('chat');

    Route::post('conversations/{conversation}/messages', [MessageController::class, 'store'])
        ->middleware('throttle:chat')
        ->name('chat.messages.store');

    // Reached by the End chat button and by the browser's own idle timer.
    Route::post('conversations/{conversation}/end', [MessageController::class, 'end'])
        ->middleware('throttle:analysis')
        ->name('chat.end');

    // `navigator.sendBeacon` cannot attach a CSRF token, so this route is signed.
    Route::post('conversations/{conversation}/close', [MessageController::class, 'endOnUnload'])
        ->middleware('throttle:analysis')
        ->name('chat.close');

    Route::get('reviews', [ReviewController::class, 'index'])->name('reviews.index');
    Route::post('conversations/{conversation}/review', [ReviewController::class, 'store'])
        ->name('reviews.store');

    // Mito's human speaking voice for "read replies aloud".
    Route::post('speech', SpeechController::class)
        ->middleware('throttle:speech')
        ->name('speech');

    // Student microphone recordings: owner plus teachers/admins only.
    Route::get('messages/{message}/audio', MessageAudioController::class)
        ->name('messages.audio');
});

/*
|--------------------------------------------------------------------------
| Teacher review
|--------------------------------------------------------------------------
*/

Route::middleware(['auth', 'teacher'])->prefix('teacher')->name('teacher.')->group(function (): void {
    Route::get('/', [DashboardController::class, 'index'])->name('dashboard');
    Route::get('students/{user}', [StudentController::class, 'show'])->name('students.show');
    Route::get('analyses/{analysis}', [AnalysisController::class, 'show'])->name('analyses.show');
    Route::patch('analyses/{analysis}', [AnalysisController::class, 'update'])->name('analyses.update');
});

/*
|--------------------------------------------------------------------------
| Admin deletion
|--------------------------------------------------------------------------
*/

Route::middleware(['auth', 'admin'])->prefix('admin')->name('admin.')->group(function (): void {
    Route::delete('users/{user}', [AdminUserController::class, 'destroy'])->name('users.destroy');
    Route::delete('conversations/{conversation}', [AdminConversationController::class, 'destroy'])->name('conversations.destroy');
});
