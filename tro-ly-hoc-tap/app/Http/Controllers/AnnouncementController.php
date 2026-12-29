<?php

namespace App\Http\Controllers;

use App\Models\Course;
use App\Models\CourseAnnouncement;
use Illuminate\Http\Request;

/** Thông báo học tập môn học: giảng viên/admin đăng & ghim; sinh viên xem các môn mình học. */
class AnnouncementController extends Controller
{
    public function index(Request $request)
    {
        $user = $request->user();
        $courses = $user->visibleCourses();
        $courseId = $request->integer('course_id') ?: null;
        if ($courseId) {
            abort_unless($courses->contains('id', $courseId), 403);
        }

        $announcements = CourseAnnouncement::with(['course:id,code,name', 'author:id,name'])
            ->whereIn('course_id', $courseId ? [$courseId] : $courses->modelKeys())
            ->latest('is_pinned')
            ->latest()
            ->paginate(12)
            ->withQueryString();

        $teachableCourses = $user->isAdmin()
            ? $courses
            : $user->courses()->wherePivot('role_in_course', 'lecturer')->orderBy('code')->get();

        return view('announcements.index', [
            'courses' => $courses,
            'teachableCourses' => $teachableCourses,
            'courseId' => $courseId,
            'announcements' => $announcements,
        ]);
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'course_id' => 'required|exists:courses,id',
            'title' => 'required|string|min:3|max:200',
            'content' => 'required|string|min:5|max:4000',
            'is_pinned' => 'nullable|boolean',
        ]);
        $course = Course::findOrFail($data['course_id']);
        abort_unless($request->user()->teaches($course), 403);

        CourseAnnouncement::create([
            'course_id' => $course->id,
            'user_id' => $request->user()->id,
            'title' => $data['title'],
            'content' => $data['content'],
            'is_pinned' => $request->boolean('is_pinned'),
        ]);

        return back()->with('status', 'Đã đăng thông báo môn học.');
    }

    public function togglePin(Request $request, CourseAnnouncement $announcement)
    {
        abort_unless($request->user()->teaches($announcement->course), 403);
        $announcement->update(['is_pinned' => ! $announcement->is_pinned]);

        return back()->with('status', $announcement->is_pinned ? 'Đã ghim thông báo.' : 'Đã bỏ ghim thông báo.');
    }

    public function destroy(Request $request, CourseAnnouncement $announcement)
    {
        abort_unless($request->user()->teaches($announcement->course), 403);
        $announcement->delete();

        return back()->with('status', 'Đã xóa thông báo.');
    }
}
