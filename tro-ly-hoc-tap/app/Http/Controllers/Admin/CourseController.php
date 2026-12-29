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
        $search = trim((string) $request->query('q', ''));
        $courses = Course::withCount(['students', 'documents', 'conversations'])
            ->with('lecturers')
            ->when($search !== '', fn ($q) => $q->where(function ($sub) use ($search) {
                $sub->where('code', 'like', "%{$search}%")->orWhere('name', 'like', "%{$search}%");
            }))
            ->orderBy('code')
            ->paginate(12)
            ->withQueryString();

        return view('admin.courses', [
            'courses' => $courses,
            'search' => $search,
            'lecturers' => User::where('role', 'lecturer')->orderBy('name')->get(['id', 'name', 'email']),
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

    /** Báo lỗi kèm lựa chọn vẫn xóa: lúc AI Service hỏng hẳn thì quản trị viên vẫn dọn được môn cũ. */
    private function aiServiceOff(Course $course)
    {
        return back()
            ->withErrors(['course' => "Chưa xóa được môn {$course->code} vì AI Service chưa chạy nên không dọn được dữ liệu tìm kiếm. Hãy bật AI Service rồi xóa lại."])
            ->with('forceDelete', route('admin.courses.destroy', $course));
    }

    /** Xóa môn: kiểm tra/dọn vector trước khi xóa file & bản ghi để tránh xóa nửa chừng. */
    public function destroy(Request $request, Course $course, AiServiceClient $ai, DocumentStorage $files)
    {
        $docs = $course->documents()->get();
        $failedVectors = 0;
        $vectorsInService = config('services.ai.chunk_store') === 'service';
        if ($vectorsInService && $docs->isNotEmpty() && ! $request->boolean('force')) {
            // Hỏi trước khi xóa: AI Service tắt giữa chừng sẽ để lại môn còn tài liệu nhưng mất vector
            try {
                $ai->health();
            } catch (Throwable $e) {
                report($e);

                return $this->aiServiceOff($course);
            }
        }

        foreach ($docs as $document) {
            try {
                $ai->deleteDocument($document->id);
            } catch (Throwable $e) {
                report($e);
                if (! $request->boolean('force')) {
                    return $this->aiServiceOff($course);
                }
                $failedVectors++;
            }
        }
        foreach ($docs as $document) {
            $files->delete($document);
        }
        $course->delete();

        $msg = $failedVectors > 0
            ? "Đã xóa môn học (lưu ý: {$failedVectors} tài liệu chưa dọn được vector do AI Service chưa chạy)."
            : 'Đã xóa môn học.';

        return back()->with('status', $msg);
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
