<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Course;
use App\Models\User;
use App\Services\AiServiceClient;
use App\Services\DocumentStorage;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Throwable;

class CourseController extends Controller
{
    /** Mã môn: chữ in hoa không dấu, số, gạch ngang/gạch dưới (ví dụ CTDL, QTM-01). */
    private function rules(?Course $course = null): array
    {
        return [
            'code' => ['required', 'string', 'max:20', 'regex:/^[A-Za-z0-9_-]+$/',
                Rule::unique('courses', 'code')->ignore($course?->id)],
            'name' => 'required|string|min:3|max:200',
            'description' => 'nullable|string|max:1000',
        ];
    }

    private function validated(Request $request, ?Course $course = null): array
    {
        $data = $request->validate($this->rules($course), [
            'code.regex' => 'Mã môn chỉ gồm chữ không dấu, số, dấu gạch ngang hoặc gạch dưới (không có khoảng trắng).',
            'name.required' => 'Vui lòng nhập tên môn.',
            'name.min' => 'Tên môn phải có ít nhất 3 ký tự.',
        ], ['name' => 'tên môn']);
        $data['code'] = strtoupper($data['code']);

        return $data;
    }

    public function index(Request $request)
    {
        $courses = Course::withCount(['documents', 'conversations'])->with('users')->orderBy('code')->get();

        return view('admin.courses', [
            'courses' => $courses,
            'lecturers' => User::where('role', 'lecturer')->orderBy('name')->get(['id', 'name', 'email']),
            'students' => User::where('role', 'student')->orderBy('name')->get(['id', 'name', 'email']),
        ]);
    }

    public function store(Request $request)
    {
        Course::create($this->validated($request));

        return back()->with('status', 'Đã tạo môn học.');
    }

    public function update(Request $request, Course $course)
    {
        $course->update($this->validated($request, $course));

        return back()->with('status', 'Đã cập nhật môn học.');
    }

    /** Xóa môn: dọn luôn vector và file gốc của từng tài liệu, không để lại dữ liệu mồ côi. */
    public function destroy(Course $course, AiServiceClient $ai, DocumentStorage $files)
    {
        foreach ($course->documents as $document) {
            try {
                $ai->deleteDocument($document->id);
            } catch (Throwable $e) {
                report($e);

                return back()->withErrors(['course' => 'Chưa xóa được môn vì AI Service chưa chạy nên không dọn được vector.']);
            }
            $files->delete($document);
            $document->delete();
        }
        $course->delete();

        return back()->with('status', 'Đã xóa môn học.');
    }

    /**
     * Gán người dùng vào môn. Vai trò trong môn phải khớp vai trò tài khoản:
     * sinh viên → Sinh viên, giảng viên → Giảng viên; không gán quản trị viên.
     */
    public function addMember(Request $request, Course $course)
    {
        $data = $request->validate([
            'user_id' => 'required|integer|exists:users,id',
            'role_in_course' => ['required', Rule::in(['student', 'lecturer'])],
        ]);
        $user = User::findOrFail($data['user_id']);

        if ($user->role === 'admin') {
            throw ValidationException::withMessages(['user_id' => 'Quản trị viên đã có quyền với mọi môn, không cần gán.']);
        }
        if ($user->role !== $data['role_in_course']) {
            throw ValidationException::withMessages(['role_in_course' => $user->role === 'lecturer'
                ? "{$user->name} là giảng viên, chỉ gán được với vai trò Giảng viên."
                : "{$user->name} là sinh viên, chỉ gán được với vai trò Sinh viên."]);
        }
        if ($course->users()->whereKey($user->id)->exists()) {
            throw ValidationException::withMessages(['user_id' => "{$user->name} đã có trong môn {$course->code}."]);
        }

        $course->users()->attach($user->id, ['role_in_course' => $data['role_in_course']]);

        return back()->with('status', "Đã gán {$user->name} vào môn {$course->code}.");
    }

    public function removeMember(Course $course, User $user)
    {
        $course->users()->detach($user->id);

        return back()->with('status', 'Đã gỡ người dùng khỏi môn.');
    }
}
