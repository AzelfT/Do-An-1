<?php

namespace App\Http\Controllers;

use App\Models\Course;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/** Sinh viên tự vào lớp bằng mã tham gia; giảng viên đổi mã hoặc đóng lớp. */
class CourseJoinController extends Controller
{
    public function store(Request $request)
    {
        $request->validate(['join_code' => 'required|string|max:20'], ['join_code.required' => 'Hãy nhập mã tham gia lớp.']);
        $course = Course::findByJoinCode($request->input('join_code'));
        if (! $course) {
            throw ValidationException::withMessages(['join_code' => 'Mã tham gia không đúng hoặc lớp đã đóng. Hãy hỏi lại giảng viên.']);
        }
        if (! $course->enroll($request->user())) {
            throw ValidationException::withMessages(['join_code' => "Bạn đã ở trong lớp {$course->code}."]);
        }

        return redirect()->route('dashboard')->with('status', "Đã vào lớp {$course->code} – {$course->name}.");
    }

    /** Mở lớp hoặc đổi sang mã mới; mã cũ hết tác dụng ngay. */
    public function renew(Request $request, Course $course)
    {
        abort_unless($request->user()->teaches($course), 403);
        $course->update(['join_code' => Course::newJoinCode()]);

        return back()->with('status', "Mã tham gia mới của lớp {$course->code} là {$course->join_code}.");
    }

    /** Đóng lớp: không ai tự vào được nữa, sinh viên đang học không bị ảnh hưởng. */
    public function close(Request $request, Course $course)
    {
        abort_unless($request->user()->teaches($course), 403);
        $course->update(['join_code' => null]);

        return back()->with('status', "Đã đóng lớp {$course->code}, sinh viên không tự vào được nữa.");
    }
}
