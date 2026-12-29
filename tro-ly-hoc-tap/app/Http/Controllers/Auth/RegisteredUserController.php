<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Auth\Events\Registered;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rules;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class RegisteredUserController extends Controller
{
    public function create(): View
    {
        return view('auth.register');
    }

    /**
     * @throws ValidationException
     */
    public function store(Request $request): RedirectResponse
    {
        $request->merge([
            'email' => strtolower(trim((string) $request->email)),
            'student_code' => trim((string) $request->student_code) !== '' ? strtoupper(trim((string) $request->student_code)) : null,
        ]);
        $request->validate([
            'name' => ['required', 'string', 'min:2', 'max:255'],
            'student_code' => ['nullable', 'string', 'max:30', 'regex:/^[A-Za-z0-9_-]+$/', 'unique:'.User::class.',student_code'],
            'email' => ['required', 'string', 'email', 'max:255', 'unique:'.User::class],
            'password' => ['required', 'confirmed', Rules\Password::min(8)->letters()->numbers()],
        ], [
            'student_code.regex' => 'MSSV chỉ gồm chữ không dấu, số, dấu gạch ngang hoặc gạch dưới.',
            'student_code.unique' => 'Mã số sinh viên này đã có tài khoản.',
            'email.unique' => 'Email này đã có tài khoản. Hãy đăng nhập hoặc dùng chức năng Quên mật khẩu.',
            'password.confirmed' => 'Mật khẩu nhập lại không khớp.',
        ]);

        // Tài khoản tự đăng ký luôn là sinh viên, cần xác minh email
        $user = User::create([
            'name' => $request->name,
            'student_code' => $request->student_code,
            'email' => $request->email,
            'password' => Hash::make($request->password),
            'role' => 'student',
        ]);

        event(new Registered($user));

        Auth::login($user);

        return redirect(route('dashboard', absolute: false));
    }
}
