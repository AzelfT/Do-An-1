<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Auth\Events\Verified;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

class VerifyEmailController extends Controller
{
    /**
     * Xác minh email từ link trong thư. Không bắt đăng nhập, vì sinh viên hay đăng ký ở máy này rồi mở thư ở máy khác;
     * link đã có chữ ký và hạn dùng, và chỉ xác minh chứ không đăng nhập hộ.
     */
    public function __invoke(Request $request, string $id, string $hash): Response
    {
        $user = $request->hasValidSignatureWhileIgnoring(['i']) ? User::find($id) : null; // InfinityFree tự thêm ?i=1
        if (! $user || ! hash_equals(sha1($user->getEmailForVerification()), $hash)) {
            return response()->view('auth.verify-result', ['user' => null], 403);
        }

        if (! $user->hasVerifiedEmail() && $user->markEmailAsVerified()) {
            event(new Verified($user));
        }

        return response()->view('auth.verify-result', ['user' => $user]);
    }
}
