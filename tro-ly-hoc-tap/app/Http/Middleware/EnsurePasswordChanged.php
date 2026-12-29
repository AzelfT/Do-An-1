<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Tài khoản do quản trị viên cấp hoặc đặt lại mật khẩu phải đổi mật khẩu tạm trước khi dùng hệ thống. */
class EnsurePasswordChanged
{
    public function handle(Request $request, Closure $next): Response
    {
        if ($request->user()?->must_change_password) {
            return $request->expectsJson()
                ? response()->json(['message' => 'Bạn cần đổi mật khẩu tạm trước khi tiếp tục.'], 403)
                : redirect()->route('password.first');
        }

        return $next($request);
    }
}
