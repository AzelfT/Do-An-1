<?php

namespace App\Http\Controllers;

use App\Models\Course;
use App\Models\Message;
use App\Models\QuizAttempt;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

/**
 * Quản lý sinh viên trong môn học: giảng viên (môn mình dạy) và quản trị viên đều dùng được.
 * Hỗ trợ tìm theo MSSV/tên/email, thêm từng sinh viên, tạo nhanh tài khoản SV, import CSV và gỡ SV.
 */
class CourseMemberController extends Controller
{
    public function index(Request $request, ?Course $course = null)
    {
        $user = $request->user();
        $courses = $user->isAdmin()
            ? Course::orderBy('code')->get()
            : $user->courses()->wherePivot('role_in_course', 'lecturer')->orderBy('code')->get();
        $course ??= $courses->first();
        if ($course) {
            abort_unless($user->teaches($course), 403);
        }

        $search = trim((string) $request->query('q', ''));
        $students = collect();
        $availableStudents = collect();
        $activity = [];

        if ($course) {
            $students = $course->users()
                ->wherePivot('role_in_course', 'student')
                ->when($search !== '', fn ($q) => $q->where(function ($sub) use ($search) {
                    $sub->where('users.name', 'like', "%{$search}%")
                        ->orWhere('users.email', 'like', "%{$search}%")
                        ->orWhere('users.student_code', 'like', "%{$search}%");
                }))
                ->orderBy('users.student_code')
                ->orderBy('users.name')
                ->get();

            $memberIds = $course->users()->pluck('users.id')->all();
            $availableStudents = User::where('role', 'student')
                ->whereNotIn('id', $memberIds)
                ->orderBy('student_code')
                ->orderBy('name')
                ->get(['id', 'student_code', 'name', 'email']);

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
                $avg = $qs->isNotEmpty()
                    ? round($qs->avg(fn ($item) => $item->total_questions ? $item->score * 100 / $item->total_questions : 0), 1)
                    : null;
                $activity[$s->id] = [
                    'questions' => (int) ($qCounts[$s->id] ?? 0),
                    'quizzes' => $qs->count(),
                    'avg_pct' => $avg,
                ];
            }
        }

        return view('courses.members', [
            'courses' => $courses,
            'course' => $course,
            'students' => $students,
            'availableStudents' => $availableStudents,
            'activity' => $activity,
            'search' => $search,
        ]);
    }

    /** Thêm sinh viên đã có tài khoản bằng user_id hoặc MSSV/email. */
    public function add(Request $request, Course $course)
    {
        abort_unless($request->user()->teaches($course), 403);
        $data = $request->validate([
            'user_id' => 'nullable|integer|exists:users,id',
            'identifier' => 'nullable|string|max:255',
        ]);

        $student = null;
        if (! empty($data['user_id'])) {
            $student = User::findOrFail($data['user_id']);
        } elseif (! empty($data['identifier'])) {
            $id = trim($data['identifier']);
            $student = User::where('student_code', strtoupper($id))
                ->orWhere('email', strtolower($id))
                ->first();
            if (! $student) {
                return back()->withErrors(['identifier' => "Không tìm thấy sinh viên với MSSV hoặc email \"{$id}\"."]);
            }
        } else {
            return back()->withErrors(['identifier' => 'Vui lòng chọn sinh viên hoặc nhập MSSV/email.']);
        }

        if ($student->role !== 'student') {
            return back()->withErrors(['identifier' => 'Giảng viên chỉ có thể thêm tài khoản có vai trò Sinh viên.']);
        }
        if ($course->users()->whereKey($student->id)->exists()) {
            return back()->withErrors(['identifier' => "{$student->name} đã có trong môn {$course->code}."]);
        }

        $course->users()->attach($student->id, ['role_in_course' => 'student']);

        return back()->with('status', "Đã thêm sinh viên {$student->name} vào môn {$course->code}.");
    }

    /** Tạo nhanh tài khoản sinh viên mới (kèm MSSV) và gán ngay vào môn học. */
    public function createAndEnroll(Request $request, Course $course)
    {
        abort_unless($request->user()->teaches($course), 403);
        $data = $request->validate([
            'student_code' => ['required', 'string', 'max:30', 'regex:/^[A-Za-z0-9_-]+$/', 'unique:users,student_code'],
            'name' => 'required|string|min:2|max:255',
            'email' => 'required|email|max:255|unique:users,email',
            'password' => 'nullable|string|min:8|max:255',
        ], [
            'student_code.regex' => 'MSSV chỉ gồm chữ không dấu, số, dấu gạch ngang hoặc gạch dưới.',
            'student_code.unique' => 'MSSV này đã tồn tại — hãy dùng mục "Thêm sinh viên có sẵn".',
            'email.unique' => 'Email này đã tồn tại — hãy dùng mục "Thêm sinh viên có sẵn".',
        ]);

        $plainPassword = ! empty($data['password']) ? $data['password'] : Str::password(10, true, true, false);
        $student = User::create([
            'student_code' => strtoupper(trim($data['student_code'])),
            'name' => trim($data['name']),
            'email' => strtolower(trim($data['email'])),
            'password' => $plainPassword,
            'role' => 'student',
        ]);
        $student->markEmailAsVerified();
        $course->users()->attach($student->id, ['role_in_course' => 'student']);

        $note = empty($data['password']) ? " (mật khẩu tạm: {$plainPassword})" : '';

        return back()->with('status', "Đã tạo tài khoản {$student->student_code} – {$student->name} và thêm vào môn {$course->code}{$note}.");
    }

    /** Import danh sách sinh viên từ CSV: mssv,ho_ten,email (có hoặc không có dòng tiêu đề). */
    public function importCsv(Request $request, Course $course)
    {
        abort_unless($request->user()->teaches($course), 403);
        $request->validate([
            'csv' => 'required|file|max:2048|mimes:csv,txt',
        ], ['csv.mimes' => 'Chỉ hỗ trợ file CSV hoặc TXT.']);

        $content = (string) file_get_contents($request->file('csv')->getRealPath());
        $content = preg_replace('/^\xEF\xBB\xBF/', '', $content); // bỏ UTF-8 BOM nếu có
        $lines = preg_split('/\r\n|\r|\n/', trim($content));

        $added = 0;
        $created = 0;
        $skipped = 0;
        foreach ($lines as $idx => $line) {
            $line = trim($line);
            if ($line === '') {
                continue;
            }
            $cols = array_map('trim', str_getcsv($line));
            if (count($cols) < 3) {
                $skipped++;
                continue;
            }
            // Bỏ qua dòng tiêu đề
            if ($idx === 0 && preg_match('/mssv|student_code|mã/i', $cols[0])) {
                continue;
            }

            [$mssv, $name, $email] = [strtoupper($cols[0]), $cols[1], strtolower($cols[2])];
            if (! filter_var($email, FILTER_VALIDATE_EMAIL) || $name === '' || ! preg_match('/^[A-Za-z0-9_-]{2,30}$/', $mssv)) {
                $skipped++;
                continue;
            }

            $user = User::where('email', $email)->orWhere('student_code', $mssv)->first();
            if ($user) {
                if ($user->role !== 'student') {
                    $skipped++;
                    continue;
                }
                if (! $user->student_code) {
                    $user->update(['student_code' => $mssv]);
                }
            } else {
                $user = User::create([
                    'student_code' => $mssv,
                    'name' => $name,
                    'email' => $email,
                    'password' => $mssv.'@Tlht', // mật khẩu mặc định ban đầu để SV đổi sau
                    'role' => 'student',
                ]);
                $user->markEmailAsVerified();
                $created++;
            }

            if (! $course->users()->whereKey($user->id)->exists()) {
                $course->users()->attach($user->id, ['role_in_course' => 'student']);
                $added++;
            } else {
                $skipped++;
            }
        }

        return back()->with('status', "Import CSV xong: thêm {$added} sinh viên vào môn (tạo mới {$created} tài khoản, bỏ qua {$skipped} dòng).");
    }

    /** Gỡ sinh viên khỏi môn (giảng viên không được gỡ giảng viên khác). */
    public function remove(Request $request, Course $course, User $user)
    {
        abort_unless($request->user()->teaches($course), 403);
        $pivot = $course->users()->whereKey($user->id)->first()?->pivot;
        abort_unless($pivot, 404);
        if (! $request->user()->isAdmin() && $pivot->role_in_course !== 'student') {
            abort(403, 'Chỉ quản trị viên mới có thể gỡ giảng viên khỏi môn.');
        }

        $course->users()->detach($user->id);

        return back()->with('status', "Đã gỡ {$user->name} khỏi môn {$course->code}.");
    }
}
