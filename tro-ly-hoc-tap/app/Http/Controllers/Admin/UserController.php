<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class UserController extends Controller
{
    public function index(Request $request)
    {
        $search = trim((string) $request->query('q', ''));
        $role = $request->query('role', '');

        $users = User::query()
            ->when($role !== '' && in_array($role, ['student', 'lecturer', 'admin'], true), fn ($q) => $q->where('role', $role))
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
            'search' => $search,
            'roleFilter' => $role,
        ]);
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'name' => 'required|string|min:2|max:255',
            'student_code' => ['nullable', 'string', 'max:30', 'regex:/^[A-Za-z0-9_-]+$/', 'unique:users,student_code'],
            'email' => 'required|email|max:255|unique:users,email',
            'password' => 'required|string|min:8|max:255',
            'role' => ['required', Rule::in(['student', 'lecturer', 'admin'])],
        ], [
            'student_code.regex' => 'MSSV chỉ gồm chữ không dấu, số, dấu gạch ngang hoặc gạch dưới.',
            'student_code.unique' => 'Mã số sinh viên này đã tồn tại.',
        ]);
        $data['email'] = strtolower($data['email']);
        $data['student_code'] = $data['role'] === 'student' && ! empty($data['student_code'])
            ? strtoupper(trim($data['student_code']))
            : null;
        // Tài khoản do quản trị viên tạo được coi là đã xác minh email
        User::create($data)->markEmailAsVerified();

        return back()->with('status', 'Đã tạo người dùng.');
    }

    public function update(Request $request, User $user)
    {
        $data = $request->validate([
            'role' => ['sometimes', 'required', Rule::in(['student', 'lecturer', 'admin'])],
            'student_code' => ['sometimes', 'nullable', 'string', 'max:30', 'regex:/^[A-Za-z0-9_-]+$/',
                Rule::unique('users', 'student_code')->ignore($user->id)],
        ], [
            'student_code.regex' => 'MSSV chỉ gồm chữ không dấu, số, dấu gạch ngang hoặc gạch dưới.',
            'student_code.unique' => 'Mã số sinh viên này đã tồn tại.',
        ]);

        if (isset($data['role'])) {
            abort_if($user->id === $request->user()->id && $data['role'] !== 'admin', 422, 'Không thể tự hạ quyền của chính mình.');
            $oldRole = $user->role;
            $newRole = $data['role'];
            DB::transaction(function () use ($user, $oldRole, $newRole, $data) {
                $updates = ['role' => $newRole];
                if ($newRole !== 'student') {
                    $updates['student_code'] = null;
                }
                if (array_key_exists('student_code', $data) && $newRole === 'student') {
                    $updates['student_code'] = $data['student_code'] ? strtoupper(trim($data['student_code'])) : null;
                }
                $user->update($updates);
                // Dọn quyền cũ trong bảng course_user khi đổi vai trò để tránh lệch dữ liệu
                if ($oldRole !== $newRole) {
                    $user->courses()->detach();
                }
            });

            return back()->with('status', $oldRole !== $data['role']
                ? 'Đã cập nhật vai trò và đặt lại phân công môn cũ.'
                : 'Đã cập nhật thông tin người dùng.');
        }

        if (array_key_exists('student_code', $data)) {
            $user->update(['student_code' => $data['student_code'] ? strtoupper(trim($data['student_code'])) : null]);
        }

        return back()->with('status', 'Đã cập nhật mã số sinh viên.');
    }

    public function destroy(Request $request, User $user)
    {
        abort_if($user->id === $request->user()->id, 422, 'Không thể tự xóa tài khoản đang đăng nhập.');
        $user->delete();

        return back()->with('status', 'Đã xóa người dùng.');
    }
}
