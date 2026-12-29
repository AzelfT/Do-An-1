<?php

namespace App\Http\Controllers;

use App\Models\Course;
use App\Models\CourseAnnouncement;
use App\Models\DailyUsage;
use App\Models\Document;
use App\Models\Message;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Http\Request;

/** Trang tổng quan: mỗi vai trò thấy việc cần làm của mình. */
class HomeController extends Controller
{
    public function __invoke(Request $request)
    {
        $user = $request->user();

        return match (true) {
            $user->isAdmin() => $this->admin(),
            $user->isLecturer() => $this->lecturer($user),
            default => $this->student($user),
        };
    }

    private function student(User $user)
    {
        $courses = $user->courses()
            ->with('lecturers:id,name')
            ->withCount(['documents as ready_docs_count' => fn ($q) => $q->where('status', 'ready')->where('is_active', true)])
            ->orderBy('code')->get();

        return view('home.student', [
            'user' => $user,
            'courses' => $courses,
            'conversations' => $user->conversations()->with('course:id,code,name')->has('messages')->latest('updated_at')->take(5)->get(),
            'announcements' => CourseAnnouncement::with(['course:id,code', 'author:id,name'])->whereIn('course_id', $courses->modelKeys())
                ->latest('is_pinned')->latest()->take(3)->get(),
            'openQuizzes' => $user->quizAttempts()->with('course:id,code')->whereNull('completed_at')->whereIn('course_id', $courses->modelKeys())
                ->latest()->take(3)->get(),
            'remainingToday' => DailyUsage::remaining($user),
            'dailyLimit' => (int) Setting::get('rag.daily_limit'),
        ]);
    }

    private function lecturer(User $user)
    {
        $courses = $user->teachingCourses()->loadCount([
            'students',
            'documents as ready_docs_count' => fn ($q) => $q->where('status', 'ready')->where('is_active', true),
            'documents as failed_docs_count' => fn ($q) => $q->where('status', 'failed'),
        ]);

        return view('home.lecturer', [
            'user' => $user,
            'courses' => $courses,
            'unanswered' => Message::query()
                ->where('role', 'assistant')->where('answered', false)
                ->whereHas('conversation', fn ($q) => $q->whereIn('course_id', $courses->modelKeys())->ofStudents())
                ->with(['parent:id,content', 'conversation.course:id,code'])
                ->latest('id')->take(20)->get()
                // nhiều sinh viên hỏi cùng một câu thì chỉ hiện lần gần nhất
                ->unique(fn ($m) => $m->conversation->course_id.mb_strtolower($m->parent?->content ?? $m->rewritten_query))->take(6),
        ]);
    }

    private function admin()
    {
        $roles = User::selectRaw('role, COUNT(*) c')->groupBy('role')->toBase()->pluck('c', 'role');

        return view('home.admin', [
            'counts' => [
                'students' => (int) ($roles['student'] ?? 0),
                'lecturers' => (int) ($roles['lecturer'] ?? 0),
                'courses' => Course::count(),
                'documents' => Document::where('status', 'ready')->count(),
            ],
            'studentsWithoutCourse' => User::where('role', 'student')->doesntHave('courses')->count(),
            'coursesWithoutLecturer' => Course::doesntHave('lecturers')->orderBy('code')->get(['id', 'code', 'name']),
            'coursesWithoutDocuments' => Course::has('lecturers')->whereDoesntHave('documents', fn ($q) => $q->where('status', 'ready'))->orderBy('code')->get(['id', 'code', 'name']),
            'failedDocuments' => Document::with('course:id,code')->where('status', 'failed')->latest()->take(5)->get(),
            'courses' => Course::with('lecturers:id,name')->withCount(['students', 'documents', 'conversations'])->orderBy('code')->take(8)->get(),
        ]);
    }
}
