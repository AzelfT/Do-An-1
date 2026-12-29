<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/** Đổi mật khẩu tạm ở lần đăng nhập đầu tiên. */
class FirstPasswordController extends Controller
{
    public function edit(Request $request): View|RedirectResponse
    {
        return $request->user()->must_change_password ? view('auth.first-password') : redirect()->route('dashboard');
    }

    public function update(Request $request): RedirectResponse
    {
        abort_unless($request->user()->must_change_password, 403);
        $data = $request->validate([
            'password' => ['required', 'confirmed', Password::min(8)->letters()->numbers()],
        ], ['password.confirmed' => 'Mật khẩu nhập lại không khớp.']);
        if (Hash::check($data['password'], $request->user()->password)) {
            throw ValidationException::withMessages(['password' => 'Hãy chọn mật khẩu khác với mật khẩu tạm.']);
        }
        $request->user()->update(['password' => $data['password'], 'must_change_password' => false]);

        return redirect()->route('dashboard')->with('status', 'Đã đổi mật khẩu.');
    }
}
