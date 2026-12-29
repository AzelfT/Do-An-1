<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Course;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/** Quản trị viên là người duy nhất cấp tài khoản: từng người hoặc cả lớp từ tệp CSV. */
class UserController extends Controller
{
    private const MESSAGES = [
        'student_code.required_if' => 'Hãy nhập MSSV của sinh viên.',
        'student_code.regex' => 'MSSV chỉ gồm chữ không dấu, số, dấu gạch ngang hoặc gạch dưới.',
        'student_code.unique' => 'Mã số sinh viên này đã tồn tại.',
        'course_id.required_if' => 'Hãy chọn lớp cho sinh viên. Chưa có lớp nào thì tạo ở trang Môn học trước.',
    ];

    public function index(Request $request)
    {
        $search = trim((string) $request->query('q', ''));
        $role = in_array($request->query('role'), ['student', 'lecturer', 'admin'], true) ? $request->query('role') : '';
        $noCourse = $request->boolean('chua_co_lop');

        $users = User::query()
            ->with('courses:id,code,name')
            ->when($role !== '', fn ($q) => $q->where('role', $role))
            ->when($noCourse, fn ($q) => $q->where('role', '!=', 'admin')->doesntHave('courses'))
            ->when($search !== '', fn ($q) => $q->where(function ($sub) use ($search) {
                $sub->where('name', 'like', "%{$search}%")
                    ->orWhere('email', 'like', "%{$search}%")
                    ->orWhere('student_code', 'like', "%{$search}%");
            }))
            ->orderBy('role')->orderBy('student_code')->orderBy('name')
            ->paginate(25)
            ->withQueryString();

        return view('admin.users', [
            'users' => $users,
            'courses' => Course::orderBy('code')->get(['id', 'code', 'name']),
            'search' => $search,
            'roleFilter' => $role,
            'noCourse' => $noCourse,
        ]);
    }

    private static function temporaryPassword(): string
    {
        return Str::password(10, letters: true, numbers: true, symbols: false);
    }

    public function store(Request $request)
    {
        $request->merge(['email' => strtolower(trim((string) $request->email)), 'student_code' => strtoupper(trim((string) $request->student_code)) ?: null]);
        $data = $request->validate([
            'role' => ['required', Rule::in(['student', 'lecturer', 'admin'])],
            'name' => 'required|string|min:2|max:255',
            'email' => 'required|email|max:255|unique:users,email',
            'student_code' => ['required_if:role,student', 'nullable', 'string', 'max:30', 'regex:/^[A-Za-z0-9_-]+$/', 'unique:users,student_code'],
            'course_id' => ['required_if:role,student', 'nullable', 'integer', 'exists:courses,id'],
        ], self::MESSAGES);

        $password = self::temporaryPassword();
        $user = DB::transaction(function () use ($data, $password) {
            $user = $this->create($data, $password);
            if (! empty($data['course_id']) && $data['role'] !== 'admin') {
                $user->courses()->attach($data['course_id'], ['role_in_course' => $data['role']]);
            }

            return $user;
        });

        return back()->with('status', "Đã tạo tài khoản cho {$user->name}.")
            ->with('credentials', [['code' => $user->student_code, 'name' => $user->name, 'email' => $user->email, 'password' => $password]]);
    }

    /** Tài khoản do quản trị viên cấp: email coi như đã xác minh, mật khẩu tạm phải đổi ở lần đăng nhập đầu. */
    private function create(array $data, string $password): User
    {
        $user = User::create([
            'name' => $data['name'],
            'email' => $data['email'],
            'student_code' => $data['role'] === 'student' ? $data['student_code'] : null,
            'role' => $data['role'],
            'password' => $password,
            'must_change_password' => true,
        ]);
        $user->markEmailAsVerified();

        return $user;
    }

    /** Cấp tài khoản cho cả lớp từ CSV mssv,ho_ten,email. Ai đã có tài khoản thì chỉ được thêm vào lớp. */
    public function import(Request $request)
    {
        $data = $request->validate([
            'course_id' => 'required|integer|exists:courses,id',
            'csv' => 'required|file|max:2048|mimes:csv,txt',
        ], ['csv.required' => 'Hãy chọn tệp CSV.', 'csv.mimes' => 'Chỉ nhận tệp CSV hoặc TXT.']);
        $course = Course::findOrFail($data['course_id']);

        $content = preg_replace('/^\xEF\xBB\xBF/', '', (string) file_get_contents($request->file('csv')->getRealPath()));
        if (! mb_check_encoding($content, 'UTF-8')) {
            return back()->withErrors(['csv' => 'Tệp không phải UTF-8 nên tên tiếng Việt sẽ bị lỗi. Trong Excel hãy lưu dạng "CSV UTF-8".']);
        }
        $lines = preg_split('/\r\n|\r|\n/', trim($content));
        if (count($lines) > 300) {
            return back()->withErrors(['csv' => 'Mỗi lần nhập tối đa 300 dòng, hãy tách tệp ra.']);
        }
        // Excel tiếng Việt lưu CSV bằng dấu chấm phẩy
        $delimiter = substr_count($lines[0], ';') > substr_count($lines[0], ',') ? ';' : ',';

        [$credentials, $joined, $already, $errors] = [[], 0, 0, []];
        foreach ($lines as $i => $line) {
            $cols = array_map('trim', str_getcsv($line, $delimiter));
            if (trim($line) === '' || ($i === 0 && preg_match('/mssv|student_code|mã/iu', $cols[0]))) {
                continue;
            }
            [$code, $name, $email] = [strtoupper($cols[0]), $cols[1] ?? '', strtolower($cols[2] ?? '')];
            $row = 'Dòng '.($i + 1);
            if (! preg_match('/^[A-Z0-9_-]{2,30}$/', $code) || mb_strlen($name) < 2 || ! filter_var($email, FILTER_VALIDATE_EMAIL)) {
                $errors[] = "{$row}: cần đủ MSSV, họ tên và email hợp lệ.";

                continue;
            }
            $byCode = User::where('student_code', $code)->first();
            $byEmail = User::where('email', $email)->first();
            if (($byCode || $byEmail) && $byCode?->id !== $byEmail?->id) {
                $errors[] = $byCode
                    ? "{$row}: MSSV {$code} đang gắn với email khác."
                    : "{$row}: email {$email} đang gắn với ".($byEmail->student_code ? 'MSSV khác' : 'tài khoản khác').'.';

                continue;
            }
            if (! $byCode) {
                $password = self::temporaryPassword();
                $byCode = $this->create(['name' => $name, 'email' => $email, 'student_code' => $code, 'role' => 'student'], $password);
                $credentials[] = ['code' => $code, 'name' => $name, 'email' => $email, 'password' => $password];
            }
            $course->enroll($byCode) ? $joined++ : $already++;
        }

        $response = back()->with('credentials', $credentials)
            ->with('status', 'Đã cấp '.count($credentials)." tài khoản mới, thêm {$joined} sinh viên vào lớp {$course->code}".($already ? ", {$already} người đã ở trong lớp." : '.'));
        if ($errors) {
            $response->withErrors(['csv' => array_merge(array_slice($errors, 0, 10), count($errors) > 10 ? ['… và '.(count($errors) - 10).' dòng khác.'] : [])]);
        }

        return $response;
    }

    public function update(Request $request, User $user)
    {
        $request->merge(array_filter([
            'email' => $request->has('email') ? strtolower(trim((string) $request->email)) : null,
            'student_code' => $request->has('student_code') ? strtoupper(trim((string) $request->student_code)) : null,
        ], fn ($v) => $v !== null));
        $newRole = $request->input('role', $user->role);
        $data = $request->validate([
            'role' => ['sometimes', 'required', Rule::in(['student', 'lecturer', 'admin'])],
            'name' => 'sometimes|required|string|min:2|max:255',
            'email' => ['sometimes', 'required', 'email', 'max:255', Rule::unique('users', 'email')->ignore($user->id)],
            'student_code' => ['sometimes', $newRole === 'student' ? 'required' : 'nullable', 'string', 'max:30', 'regex:/^[A-Za-z0-9_-]+$/',
                Rule::unique('users', 'student_code')->ignore($user->id)],
        ], self::MESSAGES + ['student_code.required' => 'Hãy nhập MSSV của sinh viên.']);

        $roleChanged = $newRole !== $user->role;
        abort_if($roleChanged && $user->id === $request->user()->id, 422, 'Không thể tự đổi vai trò của chính mình.');
        if ($newRole !== 'student') {
            $data['student_code'] = null;
        }
        DB::transaction(function () use ($user, $data, $roleChanged) {
            $user->update($data);
            if ($roleChanged) {
                $user->courses()->detach(); // vai trò trong lớp phải khớp vai trò tài khoản nên phân công cũ không còn đúng
            }
        });

        return back()->with('status', $roleChanged
            ? "Đã đổi vai trò của {$user->name} và bỏ các lớp cũ. Hãy gán lại lớp."
            : "Đã lưu thông tin của {$user->name}.");
    }

    /** Cấp lại mật khẩu tạm khi người dùng quên mật khẩu mà không nhận được email. */
    public function resetPassword(Request $request, User $user)
    {
        abort_if($user->id === $request->user()->id, 422, 'Hãy đổi mật khẩu của bạn ở trang Hồ sơ.');
        $password = self::temporaryPassword();
        $user->forceFill(['password' => $password, 'must_change_password' => true, 'remember_token' => Str::random(60)])->save();

        return back()->with('status', "Đã cấp mật khẩu tạm cho {$user->name}.")
            ->with('credentials', [['code' => $user->student_code, 'name' => $user->name, 'email' => $user->email, 'password' => $password]]);
    }

    public function destroy(Request $request, User $user)
    {
        abort_if($user->id === $request->user()->id, 422, 'Không thể tự xóa tài khoản đang đăng nhập.');
        $user->delete();

        return back()->with('status', "Đã xóa tài khoản {$user->name}.");
    }
}
