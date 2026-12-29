<?php

namespace App\Http\Controllers;

use App\Models\Course;
use App\Models\Feedback;
use App\Models\Message;
use App\Models\QuizAttempt;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;

/** Thống kê câu hỏi, token, quiz và đánh giá sao cho giảng viên, quản trị viên (FR10). */
class AnalyticsController extends Controller
{
    /** Thống kê chỉ tính sinh viên, không tính lượt giảng viên và quản trị viên dùng thử. */
    private static function students(): Builder
    {
        return User::where('role', 'student')->select('id');
    }

    /** Tin nhắn trong hội thoại của sinh viên ở các môn đã cho. */
    private function messages(array $courseIds): Builder
    {
        return Message::query()
            ->join('conversations', 'conversations.id', '=', 'messages.conversation_id')
            ->whereIn('conversations.course_id', $courseIds)
            ->whereIn('conversations.user_id', self::students());
    }

    /** Ô bắt đầu bằng = + - @ bị Excel hiểu là công thức nên thêm dấu nháy phía trước. */
    private static function csv($out, array $cells): void
    {
        fputcsv($out, array_map(fn ($v) => is_string($v) && preg_match('/^[=+\-@\t\r]/', $v) ? "'".$v : $v, $cells));
    }

    private function feedbacks(array $courseIds): Builder
    {
        return Feedback::query()
            ->join('messages', 'messages.id', '=', 'feedbacks.message_id')
            ->join('conversations', 'conversations.id', '=', 'messages.conversation_id')
            ->whereIn('conversations.course_id', $courseIds)
            ->whereIn('conversations.user_id', self::students());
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

    /** Bảng tổng hợp: mỗi môn có bao nhiêu câu hỏi, token và lượt đánh giá ở từng mức sao. */
    public function index(Request $request)
    {
        $courses = $request->user()->teachingCourses();
        $ids = $courses->modelKeys();

        $counts = $this->feedbacks($ids)
            ->selectRaw('conversations.course_id, feedbacks.rating, COUNT(*) c')
            ->groupBy('conversations.course_id', 'feedbacks.rating')
            ->toBase()->get()->groupBy('course_id');
        $questions = $this->messages($ids)->where('messages.role', 'user')
            ->selectRaw('conversations.course_id, COUNT(*) c')->groupBy('conversations.course_id')
            ->toBase()->pluck('c', 'course_id');
        $tokens = $this->messages($ids)->where('messages.role', 'assistant')
            ->selectRaw('conversations.course_id, COALESCE(SUM(messages.tokens_used), 0) t')->groupBy('conversations.course_id')
            ->toBase()->pluck('t', 'course_id');

        return view('analytics.index', [
            'overall' => self::summary($counts->flatten(1)->groupBy('rating')->map->sum('c')),
            'totalTokens' => (int) $tokens->sum(),
            'rows' => $courses->map(fn (Course $c) => [
                'course' => $c,
                'questions' => (int) ($questions[$c->id] ?? 0),
                'tokens' => (int) ($tokens[$c->id] ?? 0),
            ] + self::summary(($counts[$c->id] ?? collect())->pluck('c', 'rating'))),
        ]);
    }

    public function show(Request $request, Course $course)
    {
        abort_unless($request->user()->teaches($course), 403);
        $star = $request->validate(['sao' => 'nullable|integer|between:1,5'])['sao'] ?? null;

        $questions = $this->messages([$course->id]);

        $byDay = (clone $questions)->where('messages.role', 'user')
            ->where('messages.created_at', '>=', now()->subDays(13)->startOfDay())
            ->selectRaw('DATE(messages.created_at) d, COUNT(*) c')->groupBy('d')->pluck('c', 'd');

        $unanswered = (clone $questions)->where('messages.role', 'assistant')->where('messages.answered', false);

        // Thống kê bài làm trắc nghiệm của sinh viên trong môn
        $completedQuizzes = QuizAttempt::where('course_id', $course->id)->whereIn('user_id', self::students())->whereNotNull('completed_at')->get();
        $avgQuizPct = $completedQuizzes->isNotEmpty()
            ? round($completedQuizzes->avg(fn (QuizAttempt $q) => $q->percentage() ?? 0), 1)
            : null;

        // Chuẩn hóa chữ thường + cắt khoảng trắng để gộp câu hỏi giống nhau
        $top = (clone $questions)->where('messages.role', 'user')
            ->selectRaw('LOWER(TRIM(messages.content)) AS content, COUNT(*) c')
            ->groupByRaw('LOWER(TRIM(messages.content))')
            ->orderByDesc('c')->take(10)->get();

        return view('analytics.show', [
            'course' => $course,
            'courses' => $request->user()->teachingCourses(),
            'totalQuestions' => (clone $questions)->where('messages.role', 'user')->count(),
            'totalTokens' => (int) (clone $questions)->where('messages.role', 'assistant')->sum('messages.tokens_used'),
            'avgLatency' => (int) (clone $questions)->where('messages.role', 'assistant')->avg('messages.latency_ms'),
            'quizCount' => $completedQuizzes->count(),
            'avgQuizPct' => $avgQuizPct,
            'byDay' => $byDay,
            'top' => $top,
            'unansweredCount' => (clone $unanswered)->count(),
            'unanswered' => (clone $unanswered)
                ->with('parent:id,content')
                ->latest('messages.id')
                ->select('messages.id', 'messages.parent_id', 'messages.rewritten_query', 'messages.created_at')
                ->paginate(10, ['*'], 'unanswered_page')->withQueryString()->fragment('chua-tra-loi'),
            'ratings' => self::summary($this->feedbacks([$course->id])
                ->selectRaw('feedbacks.rating, COUNT(*) c')->groupBy('feedbacks.rating')->toBase()->pluck('c', 'rating')),
            'star' => $star ? (int) $star : null,
            'reviews' => $this->feedbacks([$course->id])->when($star, fn ($q) => $q->where('feedbacks.rating', $star))
                ->latest('feedbacks.id')->with('message.parent:id,content')->select('feedbacks.*')
                ->paginate(5)->withQueryString()->fragment('danh-gia'),
        ]);
    }

    /** Xuất báo cáo CSV (UTF-8 BOM để mở tiếng Việt chuẩn trên Excel). */
    public function export(Request $request, Course $course)
    {
        abort_unless($request->user()->teaches($course), 403);
        $type = $request->validate(['type' => 'nullable|in:reviews,unanswered,students'])['type'] ?? 'reviews';

        $filename = strtolower($course->code)."-{$type}-".now()->format('Ymd').'.csv';

        return response()->streamDownload(function () use ($course, $type) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF"); // UTF-8 BOM

            if ($type === 'reviews') {
                self::csv($out, ['Thoi gian', 'So sao', 'Cau hoi goc', 'Cau viet lai', 'Tra loi', 'Gop y']);
                $this->feedbacks([$course->id])->with('message.parent:id,content')->latest('feedbacks.id')
                    ->select('feedbacks.*')->chunk(200, function ($rows) use ($out) {
                        foreach ($rows as $f) {
                            self::csv($out, [
                                (string) $f->created_at,
                                $f->rating,
                                $f->message?->parent?->content ?? '',
                                $f->message?->rewritten_query ?? '',
                                strip_tags((string) $f->message?->content),
                                (string) $f->comment,
                            ]);
                        }
                    });
            } elseif ($type === 'unanswered') {
                self::csv($out, ['Thoi gian', 'Cau hoi goc', 'Cau viet lai']);
                $this->messages([$course->id])
                    ->where('messages.role', 'assistant')->where('messages.answered', false)
                    ->with('parent:id,content')->latest('messages.id')
                    ->select('messages.*')->chunk(200, function ($rows) use ($out) {
                        foreach ($rows as $m) {
                            self::csv($out, [(string) $m->created_at, $m->parent?->content ?? '', (string) $m->rewritten_query]);
                        }
                    });
            } else {
                self::csv($out, ['MSSV', 'Ho ten', 'Email', 'So cau hoi', 'So bai trac nghiem', 'Diem TB (%)']);
                $students = $course->users()->wherePivot('role_in_course', 'student')->orderBy('student_code')->orderBy('name')->get();
                foreach ($students as $s) {
                    $qCount = Message::query()
                        ->join('conversations', 'conversations.id', '=', 'messages.conversation_id')
                        ->where('conversations.course_id', $course->id)
                        ->where('conversations.user_id', $s->id)
                        ->where('messages.role', 'user')->count();
                    $quizzes = QuizAttempt::where('course_id', $course->id)->where('user_id', $s->id)->whereNotNull('completed_at')->get();
                    $avg = $quizzes->isNotEmpty() ? round($quizzes->avg(fn (QuizAttempt $q) => $q->percentage() ?? 0), 1) : '';
                    self::csv($out, [$s->student_code ?? '', $s->name, $s->email, $qCount, $quizzes->count(), $avg]);
                }
            }
            fclose($out);
        }, $filename, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }
}
