<?php

namespace App\Http\Controllers;

use App\Models\Course;
use App\Models\Message;
use App\Models\QuizAttempt;
use App\Models\User;
use Illuminate\Http\Request;

/**
 * Danh sách sinh viên của lớp. Giảng viên chỉ đưa sinh viên ĐÃ CÓ tài khoản vào lớp mình dạy hoặc gỡ ra;
 * việc tạo tài khoản thuộc về quản trị viên (Admin\UserController) và sinh viên tự đăng ký bằng mã tham gia.
 */
class CourseMemberController extends Controller
{
    public function index(Request $request, ?Course $course = null)
    {
        $user = $request->user();
        $courses = $user->teachingCourses();
        $course ??= $courses->first();
        if ($course) {
            abort_unless($user->teaches($course), 403);
        }

        $search = trim((string) $request->query('q', ''));
        $students = collect();
        $activity = [];

        if ($course) {
            $students = $course->students()
                ->when($search !== '', fn ($q) => $q->where(function ($sub) use ($search) {
                    $sub->where('users.name', 'like', "%{$search}%")
                        ->orWhere('users.email', 'like', "%{$search}%")
                        ->orWhere('users.student_code', 'like', "%{$search}%");
                }))
                ->orderBy('users.student_code')
                ->orderBy('users.name')
                ->get();

            $qCounts = Message::query()
                ->join('conversations', 'conversations.id', '=', 'messages.conversation_id')
                ->where('conversations.course_id', $course->id)
                ->where('messages.role', 'user')
                ->selectRaw('conversations.user_id, COUNT(*) c')
                ->groupBy('conversations.user_id')
                ->toBase()->pluck('c', 'user_id');

            $quizStats = QuizAttempt::where('course_id', $course->id)
                ->whereNotNull('completed_at')
                ->get(['user_id', 'score', 'total_questions'])
                ->groupBy('user_id');

            foreach ($students as $s) {
                $qs = $quizStats[$s->id] ?? collect();
                $activity[$s->id] = [
                    'questions' => (int) ($qCounts[$s->id] ?? 0),
                    'quizzes' => $qs->count(),
                    'avg_pct' => $qs->isNotEmpty()
                        ? round($qs->avg(fn ($q) => $q->total_questions ? $q->score * 100 / $q->total_questions : 0), 1)
                        : null,
                ];
            }
        }

        return view('courses.members', [
            'courses' => $courses,
            'course' => $course,
            'students' => $students,
            'totalStudents' => $course ? $course->students()->count() : 0,
            'activity' => $activity,
            'search' => $search,
        ]);
    }

    /**
     * Thêm sinh viên đã có tài khoản: mỗi dòng một người, có MSSV hoặc email.
     * Dòng nhiều cột (dán từ Excel, CSV) thì lấy cột đầu tiên khớp với một tài khoản.
     */
    public function add(Request $request, Course $course)
    {
        abort_unless($request->user()->teaches($course), 403);
        $data = $request->validate(['identifiers' => 'required|string|max:20000'], [
            'identifiers.required' => 'Hãy nhập ít nhất một MSSV hoặc email.',
        ]);

        $rows = collect(preg_split('/\r\n|\r|\n/', $data['identifiers']))
            ->map(fn ($line) => array_values(array_filter(array_map('trim', preg_split('/[,;\t]+/', $line)), fn ($v) => $v !== '')))
            ->filter()->values();
        $tokens = $rows->flatten();
        $students = User::where('role', 'student')
            ->where(fn ($q) => $q->whereIn('student_code', $tokens->map(fn ($t) => strtoupper($t)))
                ->orWhereIn('email', $tokens->map(fn ($t) => strtolower($t))))
            ->get();
        $byCode = $students->whereNotNull('student_code')->keyBy(fn ($s) => strtoupper($s->student_code));
        $byEmail = $students->keyBy(fn ($s) => strtolower($s->email));

        [$added, $already, $missing] = [0, 0, []];
        foreach ($rows as $i => $cols) {
            $student = null;
            foreach ($cols as $col) {
                if ($student = $byCode[strtoupper($col)] ?? $byEmail[strtolower($col)] ?? null) {
                    break;
                }
            }
            if (! $student) {
                $isHeader = $i === 0 && preg_match('/mssv|mã|email|họ|ho_ten/iu', $cols[0]);
                if (! $isHeader) {
                    $missing[] = $cols[0];
                }

                continue;
            }
            $course->enroll($student) ? $added++ : $already++;
        }

        $response = back();
        if ($added || $already) {
            $response->with('status', "Đã thêm {$added} sinh viên vào lớp {$course->code}".($already ? ", {$already} người đã ở trong lớp từ trước." : '.'));
        }
        if ($missing) {
            $shown = implode(', ', array_slice($missing, 0, 10)).(count($missing) > 10 ? '…' : '');
            $hint = $course->join_code ? " Gửi các bạn này mã tham gia {$course->join_code} để tự đăng ký, hoặc nhờ quản trị viên cấp tài khoản." : ' Nhờ quản trị viên cấp tài khoản trước.';
            $response->withErrors(['identifiers' => count($missing)." sinh viên chưa có tài khoản: {$shown}.{$hint}"]);
        }

        return $response;
    }

    /** Gỡ sinh viên khỏi lớp; việc gỡ giảng viên do quản trị viên làm ở trang Môn học. */
    public function remove(Request $request, Course $course, User $user)
    {
        abort_unless($request->user()->teaches($course), 403);
        abort_unless($course->students()->whereKey($user->id)->exists(), 404);
        $course->users()->detach($user->id);

        return back()->with('status', "Đã gỡ {$user->name} khỏi lớp {$course->code}. Bạn ấy vẫn xem lại được hội thoại cũ nhưng không hỏi tiếp được.");
    }
}
