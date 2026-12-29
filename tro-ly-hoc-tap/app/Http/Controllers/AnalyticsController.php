<?php

namespace App\Http\Controllers;

use App\Models\Course;
use App\Models\Feedback;
use App\Models\Message;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;

/** Thống kê câu hỏi và đánh giá sao cho giảng viên, quản trị viên (FR10). */
class AnalyticsController extends Controller
{
    /** Quản trị viên xem mọi môn, giảng viên chỉ xem môn mình dạy. */
    private function courses(User $user): Collection
    {
        return $user->isAdmin()
            ? Course::orderBy('code')->get()
            : $user->courses()->wherePivot('role_in_course', 'lecturer')->orderBy('code')->get();
    }

    private function feedbacks(array $courseIds): Builder
    {
        return Feedback::query()
            ->join('messages', 'messages.id', '=', 'feedbacks.message_id')
            ->join('conversations', 'conversations.id', '=', 'messages.conversation_id')
            ->whereIn('conversations.course_id', $courseIds);
    }

    /** Đủ 5 mức từ 5 sao xuống 1 sao, mức chưa có ai chọn là 0. */
    private static function summary(Collection $countByStar): array
    {
        $stars = collect([5, 4, 3, 2, 1])->mapWithKeys(fn ($s) => [$s => (int) ($countByStar[$s] ?? 0)]);
        $total = $stars->sum();

        return [
            'stars' => $stars,
            'total' => $total,
            'average' => $total ? round($stars->map(fn ($n, $s) => $n * $s)->sum() / $total, 1) : null,
        ];
    }

    /** Bảng tổng hợp: mỗi môn có bao nhiêu lượt đánh giá ở từng mức sao. */
    public function index(Request $request)
    {
        $courses = $this->courses($request->user());
        $ids = $courses->modelKeys();

        $counts = $this->feedbacks($ids)
            ->selectRaw('conversations.course_id, feedbacks.rating, COUNT(*) c')
            ->groupBy('conversations.course_id', 'feedbacks.rating')
            ->toBase()->get()->groupBy('course_id');
        $questions = Message::query()
            ->join('conversations', 'conversations.id', '=', 'messages.conversation_id')
            ->whereIn('conversations.course_id', $ids)->where('messages.role', 'user')
            ->selectRaw('conversations.course_id, COUNT(*) c')->groupBy('conversations.course_id')
            ->toBase()->pluck('c', 'course_id');

        return view('analytics.index', [
            'overall' => self::summary($counts->flatten(1)->groupBy('rating')->map->sum('c')),
            'rows' => $courses->map(fn (Course $c) => [
                'course' => $c,
                'questions' => (int) ($questions[$c->id] ?? 0),
            ] + self::summary(($counts[$c->id] ?? collect())->pluck('c', 'rating'))),
        ]);
    }

    public function show(Request $request, Course $course)
    {
        abort_unless($request->user()->teaches($course), 403);
        $star = $request->validate(['sao' => 'nullable|integer|between:1,5'])['sao'] ?? null;

        $questions = Message::query()
            ->join('conversations', 'conversations.id', '=', 'messages.conversation_id')
            ->where('conversations.course_id', $course->id);

        $byDay = (clone $questions)->where('messages.role', 'user')
            ->where('messages.created_at', '>=', now()->subDays(13)->startOfDay())
            ->selectRaw('DATE(messages.created_at) d, COUNT(*) c')->groupBy('d')->pluck('c', 'd');

        $unanswered = (clone $questions)->where('messages.role', 'assistant')->where('messages.answered', false);

        return view('analytics.show', [
            'course' => $course,
            'courses' => $this->courses($request->user()),
            'totalQuestions' => (clone $questions)->where('messages.role', 'user')->count(),
            'avgLatency' => (int) (clone $questions)->where('messages.role', 'assistant')->avg('messages.latency_ms'),
            'byDay' => $byDay,
            'top' => (clone $questions)->where('messages.role', 'user')
                ->selectRaw('messages.content, COUNT(*) c')->groupBy('messages.content')->orderByDesc('c')->take(10)->get(),
            'unansweredCount' => (clone $unanswered)->count(),
            'unanswered' => $unanswered->latest('messages.id')->take(20)
                ->get(['messages.id', 'messages.rewritten_query', 'messages.created_at']),
            'ratings' => self::summary($this->feedbacks([$course->id])
                ->selectRaw('feedbacks.rating, COUNT(*) c')->groupBy('feedbacks.rating')->toBase()->pluck('c', 'rating')),
            'star' => $star ? (int) $star : null,
            'reviews' => $this->feedbacks([$course->id])->when($star, fn ($q) => $q->where('feedbacks.rating', $star))
                ->latest('feedbacks.id')->with('message')->select('feedbacks.*')
                ->paginate(10)->withQueryString()->fragment('danh-gia'),
        ]);
    }
}
