<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\Course;
use App\Models\User;
use Illuminate\Auth\Events\Registered;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rules;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Throwable;

/**
 * Sinh viên tự đăng ký. Bắt buộc có mã tham gia do giảng viên cấp nên tài khoản nào tạo ra cũng thuộc một lớp;
 * tài khoản giảng viên và quản trị viên chỉ do quản trị viên tạo.
 */
class RegisteredUserController extends Controller
{
    public function create(Request $request): View
    {
        return view('auth.register', ['joinCode' => Course::normalizeJoinCode($request->query('ma'))]);
    }

    /**
     * @throws ValidationException
     */
    public function store(Request $request): RedirectResponse
    {
        $request->merge([
            'join_code' => Course::normalizeJoinCode($request->join_code),
            'email' => strtolower(trim((string) $request->email)),
            'student_code' => strtoupper(trim((string) $request->student_code)),
        ]);
        $data = $request->validate([
            'join_code' => ['required', 'string', 'exists:courses,join_code'],
            'student_code' => ['required', 'string', 'max:30', 'regex:/^[A-Za-z0-9_-]+$/', 'unique:'.User::class.',student_code'],
            'name' => ['required', 'string', 'min:2', 'max:255'],
            'email' => ['required', 'string', 'email', 'max:255', 'unique:'.User::class],
            'password' => ['required', 'confirmed', Rules\Password::min(8)->letters()->numbers()],
        ], [
            'join_code.required' => 'Hãy nhập mã tham gia lớp do giảng viên cung cấp.',
            'join_code.exists' => 'Mã tham gia không đúng hoặc lớp đã đóng. Hãy hỏi lại giảng viên.',
            'student_code.regex' => 'MSSV chỉ gồm chữ không dấu, số, dấu gạch ngang hoặc gạch dưới.',
            'student_code.unique' => 'Mã số sinh viên này đã có tài khoản. Nếu không phải bạn tạo, hãy báo quản trị viên.',
            'email.unique' => 'Email này đã có tài khoản. Hãy đăng nhập hoặc dùng chức năng Quên mật khẩu.',
            'password.confirmed' => 'Mật khẩu nhập lại không khớp.',
        ]);

        $course = Course::findByJoinCode($data['join_code']);
        $user = DB::transaction(function () use ($data, $course) {
            $user = User::create([
                'name' => $data['name'],
                'student_code' => $data['student_code'],
                'email' => $data['email'],
                'password' => $data['password'],
                'role' => 'student',
            ]);
            $course->enroll($user);

            return $user;
        });

        // MAIL_MAILER=log nghĩa là máy này không gửi thư thật: người dùng sẽ không bao giờ nhận được liên kết xác minh
        if (config('mail.default') === 'log') {
            $user->markEmailAsVerified();
        }
        try {
            event(new Registered($user));
        } catch (Throwable $e) {
            report($e); // chưa gửi được thư thì tài khoản vẫn được tạo, trang xác minh có nút gửi lại
        }

        Auth::login($user);

        return redirect(route('dashboard', absolute: false))->with('status', "Đã tạo tài khoản và vào lớp {$course->code} – {$course->name}.");
    }
}
