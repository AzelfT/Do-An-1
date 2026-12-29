<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class UserController extends Controller
{
    public function index()
    {
        return view('admin.users', ['users' => User::orderBy('role')->orderBy('name')->paginate(30)]);
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'name' => 'required|string|min:2|max:255',
            'email' => 'required|email|max:255|unique:users,email',
            'password' => 'required|string|min:8|max:255',
            'role' => ['required', Rule::in(['student', 'lecturer', 'admin'])],
        ]);
        $data['email'] = strtolower($data['email']);
        // Tài khoản do quản trị viên tạo được coi là đã xác minh email
        User::create($data)->markEmailAsVerified();

        return back()->with('status', 'Đã tạo người dùng.');
    }

    public function update(Request $request, User $user)
    {
        $data = $request->validate(['role' => ['required', Rule::in(['student', 'lecturer', 'admin'])]]);
        abort_if($user->id === $request->user()->id && $data['role'] !== 'admin', 422, 'Không thể tự hạ quyền của chính mình.');
        $user->update($data);

        return back()->with('status', 'Đã cập nhật vai trò.');
    }

    public function destroy(Request $request, User $user)
    {
        abort_if($user->id === $request->user()->id, 422, 'Không thể tự xóa tài khoản đang đăng nhập.');
        $user->delete();

        return back()->with('status', 'Đã xóa người dùng.');
    }
}
