<?php

use App\Http\Controllers\Admin\CourseController;
use App\Http\Controllers\Admin\SettingController;
use App\Http\Controllers\Admin\UserController;
use App\Http\Controllers\AnalyticsController;
use App\Http\Controllers\ChatController;
use App\Http\Controllers\DocumentController;
use App\Http\Controllers\ProfileController;
use Illuminate\Support\Facades\Route;

Route::get('/', fn () => auth()->check() ? redirect()->route('dashboard') : redirect()->route('login'));

// Mỗi vai trò vào màn hình chính của mình
Route::get('/dashboard', function () {
    return match (auth()->user()->role) {
        'admin' => redirect()->route('admin.courses.index'),
        'lecturer' => redirect()->route('documents.index'),
        default => redirect()->route('chat.index'),
    };
})->middleware(['auth', 'verified'])->name('dashboard');

Route::middleware('auth')->group(function () {
    Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::patch('/profile', [ProfileController::class, 'update'])->name('profile.update');
    Route::delete('/profile', [ProfileController::class, 'destroy'])->name('profile.destroy');
});

// Các chức năng chính chỉ dành cho tài khoản đã xác minh email
Route::middleware(['auth', 'verified'])->group(function () {

    // Hỏi đáp
    Route::get('/chat', [ChatController::class, 'index'])->name('chat.index');
    Route::get('/chat/{conversation}', [ChatController::class, 'index'])->name('chat.show');
    Route::post('/conversations', [ChatController::class, 'store'])->name('conversations.store');
    Route::patch('/conversations/{conversation}', [ChatController::class, 'rename'])->name('conversations.rename');
    Route::delete('/conversations/{conversation}', [ChatController::class, 'destroy'])->name('conversations.destroy');
    Route::post('/conversations/{conversation}/messages', [ChatController::class, 'send'])->name('messages.send');
    Route::post('/messages/{message}/feedback', [ChatController::class, 'feedback'])->name('messages.feedback');
    Route::post('/messages/{message}/suggestions', [ChatController::class, 'suggestions'])->name('messages.suggestions');
    Route::get('/chunks/{chunk}', [ChatController::class, 'chunk'])->name('chunks.show');

    // Giảng viên (admin cũng dùng được)
    Route::middleware('role:lecturer,admin')->group(function () {
        Route::get('/documents/{course?}', [DocumentController::class, 'index'])->name('documents.index');
        Route::get('/courses/{course}/documents/status', [DocumentController::class, 'status'])->name('documents.status');
        Route::post('/courses/{course}/documents', [DocumentController::class, 'store'])->name('documents.store');
        Route::post('/documents/{document}/reindex', [DocumentController::class, 'reindex'])->name('documents.reindex');
        Route::delete('/documents/{document}', [DocumentController::class, 'destroy'])->name('documents.destroy');
        Route::get('/analytics', [AnalyticsController::class, 'index'])->name('analytics.index');
        Route::get('/courses/{course}/analytics', [AnalyticsController::class, 'show'])->name('analytics.show');
    });

    // Quản trị
    Route::middleware('role:admin')->prefix('admin')->name('admin.')->group(function () {
        Route::resource('users', UserController::class)->only(['index', 'store', 'update', 'destroy']);
        Route::resource('courses', CourseController::class)->only(['index', 'store', 'update', 'destroy']);
        Route::post('courses/{course}/members', [CourseController::class, 'addMember'])->name('courses.members.add');
        Route::delete('courses/{course}/members/{user}', [CourseController::class, 'removeMember'])->name('courses.members.remove');
        Route::get('settings', [SettingController::class, 'edit'])->name('settings.edit');
        Route::put('settings', [SettingController::class, 'update'])->name('settings.update');
    });
});

require __DIR__.'/auth.php';
