<?php

namespace App\Http\Controllers;

use App\Models\Course;
use App\Models\Message;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** Thống kê câu hỏi cho giảng viên (FR10). */
class AnalyticsController extends Controller
{
    public function show(Request $request, Course $course)
    {
        abort_unless($request->user()->teaches($course), 403);

        $questions = Message::query()
            ->join('conversations', 'conversations.id', '=', 'messages.conversation_id')
            ->where('conversations.course_id', $course->id);

        $byDay = (clone $questions)->where('messages.role', 'user')
            ->where('messages.created_at', '>=', now()->subDays(13)->startOfDay())
            ->selectRaw('DATE(messages.created_at) d, COUNT(*) c')->groupBy('d')->pluck('c', 'd');

        $unanswered = (clone $questions)->where('messages.role', 'assistant')->where('messages.answered', false)
            ->latest('messages.id')->take(20)->get(['messages.id', 'messages.rewritten_query', 'messages.created_at']);

        $ratings = DB::table('feedbacks')
            ->join('messages', 'messages.id', '=', 'feedbacks.message_id')
            ->join('conversations', 'conversations.id', '=', 'messages.conversation_id')
            ->where('conversations.course_id', $course->id)
            ->selectRaw('SUM(rating = 1) good, COUNT(*) total')->first();

        return view('analytics.show', [
            'course' => $course,
            'courses' => $request->user()->isAdmin() ? Course::orderBy('code')->get()
                : $request->user()->courses()->wherePivot('role_in_course', 'lecturer')->get(),
            'totalQuestions' => (clone $questions)->where('messages.role', 'user')->count(),
            'avgLatency' => (int) (clone $questions)->where('messages.role', 'assistant')->avg('messages.latency_ms'),
            'byDay' => $byDay,
            'top' => (clone $questions)->where('messages.role', 'user')
                ->selectRaw('messages.content, COUNT(*) c')->groupBy('messages.content')->orderByDesc('c')->take(10)->get(),
            'unanswered' => $unanswered,
            'ratings' => $ratings,
        ]);
    }
}
