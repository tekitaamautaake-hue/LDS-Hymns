<?php

use App\Http\Controllers\Admin\AdminUserController;
use App\Http\Controllers\Admin\AuthController;
use App\Http\Controllers\Admin\HymnController;
use App\Http\Controllers\Admin\HymnPracticeController;
use App\Http\Controllers\Admin\HymnPracticePartController;
use App\Http\Controllers\Admin\MessageController;
use App\Http\Controllers\Admin\TopicController;
use App\Http\Controllers\PracticeController;
use Illuminate\Support\Facades\Route;

Route::redirect('/', '/admin/hymns');

// Public privacy policy page — use this address in Google Play and the App Store.
Route::view('/privacy', 'privacy')->name('privacy');

// Public ward practice page.
Route::get('/practice/{number?}', [PracticeController::class, 'show'])
    ->whereNumber('number')
    ->name('practice');

Route::middleware('guest')->group(function () {
    Route::get('/login', [AuthController::class, 'show'])->name('login');
    Route::post('/login', [AuthController::class, 'login'])->middleware('throttle:10,1');
});

Route::post('/logout', [AuthController::class, 'logout'])->middleware('auth')->name('logout');

Route::middleware('auth')->prefix('admin')->name('admin.')->group(function () {
    Route::post('hymns/generate-verses', [HymnController::class, 'generateVerses'])
        ->middleware('throttle:5,1')
        ->name('hymns.generate-verses');
    Route::resource('hymns', HymnController::class)->except('show');
    Route::get('hymns/{hymn}/practice', [HymnController::class, 'practice'])->name('hymns.practice');
    Route::post('hymns/{hymn}/practice-parts/{part}', [HymnPracticePartController::class, 'store'])
        ->where('part', 's|a|t|b|all')
        ->name('hymns.practice-parts.store');
    Route::delete('hymns/{hymn}/practice-parts/{part}', [HymnPracticePartController::class, 'destroy'])
        ->where('part', 's|a|t|b|all')
        ->name('hymns.practice-parts.destroy');
    Route::post('hymns/{hymn}/musicxml/generate', [HymnPracticeController::class, 'generateMusicXml'])
        ->middleware('throttle:5,1')
        ->name('hymns.musicxml.generate');
    Route::post('hymns/{hymn}/musicxml', [HymnPracticeController::class, 'uploadMusicXml'])
        ->name('hymns.musicxml.upload');
    Route::post('hymns/{hymn}/musicxml/save', [HymnPracticeController::class, 'saveGeneratedMusicXml'])
        ->name('hymns.musicxml.save');
    Route::delete('hymns/{hymn}/musicxml', [HymnPracticeController::class, 'destroyMusicXml'])
        ->name('hymns.musicxml.destroy');
    Route::post('hymns/{hymn}/practice-timings', [HymnPracticeController::class, 'saveLineTimings'])
        ->name('hymns.practice-timings.store');
    Route::delete('hymns/{hymn}/practice-timings', [HymnPracticeController::class, 'destroyLineTimings'])
        ->name('hymns.practice-timings.destroy');

    Route::get('messages', [MessageController::class, 'index'])->name('messages.index');
    Route::patch('messages/{message}/read', [MessageController::class, 'toggleRead'])->name('messages.toggle');
    Route::delete('messages/{message}', [MessageController::class, 'destroy'])->name('messages.destroy');

    Route::get('topics', [TopicController::class, 'index'])->name('topics.index');
    Route::post('topics', [TopicController::class, 'store'])->name('topics.store');
    Route::patch('topics/{topic}', [TopicController::class, 'update'])->name('topics.update');
    Route::delete('topics/{topic}', [TopicController::class, 'destroy'])->name('topics.destroy');

    Route::get('admins', [AdminUserController::class, 'index'])->name('admins.index');
    Route::post('admins', [AdminUserController::class, 'store'])->name('admins.store');
    Route::delete('admins/{user}', [AdminUserController::class, 'destroy'])->name('admins.destroy');
});
