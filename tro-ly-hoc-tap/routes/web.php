<?php

use App\Http\Controllers\Admin\CourseController;
use App\Http\Controllers\Admin\SettingController;
use App\Http\Controllers\Admin\UserController;
use App\Http\Controllers\AnalyticsController;
use App\Http\Controllers\AnnouncementController;
use App\Http\Controllers\BookmarkController;
use App\Http\Controllers\ChatController;
use App\Http\Controllers\CourseJoinController;
use App\Http\Controllers\CourseMemberController;
use App\Http\Controllers\DocumentController;
use App\Http\Controllers\HomeController;
use App\Http\Controllers\MaterialController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\QuizController;
use Illuminate\Support\Facades\Route;

Route::get('/', fn () => auth()->check() ? redirect()->route('dashboard') : redirect()->route('login'));

Route::middleware('auth')->group(function () {
    Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::patch('/profile', [ProfileController::class, 'update'])->name('profile.update');
    Route::delete('/profile', [ProfileController::class, 'destroy'])->name('profile.destroy');
});

// Các chức năng chính chỉ dành cho tài khoản đã xác minh email
Route::middleware(['auth', 'verified', 'password.changed'])->group(function () {

    // Trang tổng quan theo vai trò
    Route::get('/dashboard', HomeController::class)->name('dashboard');

    // Sinh viên tự vào lớp bằng mã tham gia (giới hạn số lần thử để không dò được mã)
    Route::post('/join', [CourseJoinController::class, 'store'])->middleware(['role:student', 'throttle:10,1'])->name('courses.join');

    // Hỏi đáp
    // Địa chỉ không được chứa chữ "chat": InfinityFree chặn (403) để ngăn phòng chat trực tiếp
    Route::get('/hoi-dap', [ChatController::class, 'index'])->name('chat.index');
    Route::get('/hoi-dap/{conversation}', [ChatController::class, 'index'])->name('chat.show');
    Route::post('/conversations', [ChatController::class, 'store'])->name('conversations.store');
    Route::patch('/conversations/{conversation}', [ChatController::class, 'rename'])->name('conversations.rename');
    Route::get('/conversations/{conversation}/export', [ChatController::class, 'export'])->name('conversations.export');
    Route::delete('/conversations/{conversation}', [ChatController::class, 'destroy'])->name('conversations.destroy');
    Route::post('/conversations/{conversation}/messages', [ChatController::class, 'send'])
        ->middleware('throttle:30,1')->name('messages.send');
    Route::post('/messages/{message}/feedback', [ChatController::class, 'feedback'])->name('messages.feedback');
    Route::post('/messages/{message}/suggestions', [ChatController::class, 'suggestions'])
        ->middleware('throttle:15,1')->name('messages.suggestions');
    Route::get('/chunks/{chunk}', [ChatController::class, 'chunk'])->name('chunks.show');

    // Sổ tay ôn tập (Bookmarks)
    Route::get('/bookmarks', [BookmarkController::class, 'index'])->name('bookmarks.index');
    Route::post('/messages/{message}/bookmark', [BookmarkController::class, 'store'])->name('bookmarks.store');
    Route::patch('/bookmarks/{bookmark}', [BookmarkController::class, 'update'])->name('bookmarks.update');
    Route::delete('/bookmarks/{bookmark}', [BookmarkController::class, 'destroy'])->name('bookmarks.destroy');

    // Kho tài liệu học tập & tóm tắt AI (cho cả sinh viên, giảng viên, admin)
    Route::get('/materials/{course?}', [MaterialController::class, 'index'])->name('materials.index');
    Route::post('/materials/{document}/summarize', [MaterialController::class, 'summarize'])
        ->middleware('throttle:15,1')->name('materials.summarize');
    Route::get('/documents/{document}/download', [DocumentController::class, 'download'])->name('documents.download');

    // Trắc nghiệm ôn tập AI (cho cả sinh viên, giảng viên, admin)
    Route::get('/quizzes', [QuizController::class, 'index'])->name('quizzes.index');
    Route::post('/quizzes', [QuizController::class, 'generate'])
        ->middleware('throttle:15,1')->name('quizzes.generate');
    Route::get('/quizzes/{quiz}', [QuizController::class, 'show'])->name('quizzes.show');
    Route::post('/quizzes/{quiz}/submit', [QuizController::class, 'submit'])->name('quizzes.submit');
    Route::post('/quizzes/{quiz}/retake', [QuizController::class, 'retake'])->name('quizzes.retake');
    Route::get('/quizzes/{quiz}/export', [QuizController::class, 'export'])->name('quizzes.export');
    Route::delete('/quizzes/{quiz}', [QuizController::class, 'destroy'])->name('quizzes.destroy');

    // Thông báo môn học
    Route::get('/announcements', [AnnouncementController::class, 'index'])->name('announcements.index');

    // Giảng viên (admin cũng dùng được)
    Route::middleware('role:lecturer,admin')->group(function () {
        Route::get('/documents/{course?}', [DocumentController::class, 'index'])->name('documents.index');
        Route::get('/courses/{course}/documents/status', [DocumentController::class, 'status'])->name('documents.status');
        Route::post('/courses/{course}/documents', [DocumentController::class, 'store'])->name('documents.store');
        Route::post('/documents/{document}/reindex', [DocumentController::class, 'reindex'])->name('documents.reindex');
        Route::patch('/documents/{document}/toggle', [DocumentController::class, 'toggle'])->name('documents.toggle');
        Route::delete('/documents/{document}', [DocumentController::class, 'destroy'])->name('documents.destroy');

        // Sinh viên của lớp: thêm người đã có tài khoản, gỡ, và mã tham gia. Tạo tài khoản là việc của quản trị viên
        Route::get('/members/{course?}', [CourseMemberController::class, 'index'])->name('courses.members.index');
        Route::post('/courses/{course}/students', [CourseMemberController::class, 'add'])->name('courses.students.add');
        Route::delete('/courses/{course}/students/{user}', [CourseMemberController::class, 'remove'])->name('courses.students.remove');
        Route::post('/courses/{course}/join-code', [CourseJoinController::class, 'renew'])->name('courses.join-code.renew');
        Route::delete('/courses/{course}/join-code', [CourseJoinController::class, 'close'])->name('courses.join-code.close');

        // Đăng/ghim/xóa thông báo môn học
        Route::post('/announcements', [AnnouncementController::class, 'store'])->name('announcements.store');
        Route::patch('/announcements/{announcement}/pin', [AnnouncementController::class, 'togglePin'])->name('announcements.pin');
        Route::delete('/announcements/{announcement}', [AnnouncementController::class, 'destroy'])->name('announcements.destroy');

        // Thống kê & xuất báo cáo CSV
        Route::get('/analytics', [AnalyticsController::class, 'index'])->name('analytics.index');
        Route::get('/courses/{course}/analytics', [AnalyticsController::class, 'show'])->name('analytics.show');
        Route::get('/courses/{course}/analytics/export', [AnalyticsController::class, 'export'])->name('analytics.export');
    });

    // Quản trị
    Route::middleware('role:admin')->prefix('admin')->name('admin.')->group(function () {
        Route::resource('users', UserController::class)->only(['index', 'store', 'update', 'destroy']);
        Route::post('users/import', [UserController::class, 'import'])->name('users.import');
        Route::post('users/{user}/reset-password', [UserController::class, 'resetPassword'])->name('users.reset-password');
        Route::resource('courses', CourseController::class)->only(['index', 'store', 'update', 'destroy']);
        Route::post('courses/{course}/members', [CourseController::class, 'addMember'])->name('courses.members.add');
        Route::delete('courses/{course}/members/{user}', [CourseController::class, 'removeMember'])->name('courses.members.remove');
        Route::get('settings', [SettingController::class, 'edit'])->name('settings.edit');
        Route::put('settings', [SettingController::class, 'update'])->name('settings.update');
    });
});

require __DIR__.'/auth.php';
