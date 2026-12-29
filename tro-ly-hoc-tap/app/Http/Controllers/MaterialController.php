<?php

namespace App\Http\Controllers;

use App\Models\Course;
use App\Models\DailyUsage;
use App\Models\Document;
use App\Models\Setting;
use App\Services\AiServiceClient;
use Illuminate\Http\Request;
use RuntimeException;
use Throwable;

/** Kho tài liệu học tập & tóm tắt AI cho sinh viên, giảng viên, quản trị viên. */
class MaterialController extends Controller
{
    public function index(Request $request, ?Course $course = null)
    {
        $user = $request->user();
        $courses = $user->visibleCourses();
        // Chưa chọn môn thì mở môn đầu tiên đã có tài liệu, giống trang Trắc nghiệm
        $course ??= $courses->loadCount(['documents as ready_docs_count' => fn ($q) => $q->where('status', 'ready')->where('is_active', true)])
            ->sortByDesc(fn ($c) => $c->ready_docs_count > 0)->first();
        if ($course) {
            abort_unless($user->canAccessCourse($course), 403);
        }

        $search = trim((string) $request->query('q', ''));
        $documents = $course
            ? $course->documents()
                ->where('status', 'ready')
                ->where('is_active', true)
                ->when($search !== '', fn ($q) => $q->where(function ($sub) use ($search) {
                    $sub->where('original_name', 'like', "%{$search}%")
                        ->orWhere('chapter', 'like', "%{$search}%");
                }))
                ->orderByRaw('CASE WHEN chapter IS NULL OR chapter = "" THEN 1 ELSE 0 END')
                ->orderBy('chapter')
                ->latest()
                ->get()
            : collect();

        return view('materials.index', [
            'courses' => $courses,
            'course' => $course,
            'documents' => $documents,
            'search' => $search,
        ]);
    }

    /** Xem / tạo bản tóm tắt AI cho tài liệu (lưu cache trong cột documents.summary). */
    public function summarize(Request $request, Document $document, AiServiceClient $ai)
    {
        $user = $request->user();
        $isTeacher = $user->teaches($document->course);
        abort_unless($isTeacher || ($user->canAccessCourse($document->course) && $document->is_active && $document->status === 'ready'), 403);

        $refresh = $request->boolean('refresh') && $isTeacher;
        if (! $refresh && ! empty($document->summary)) {
            return response()->json(['summary' => $document->summary, 'cached' => true]);
        }

        $dailyLimit = (int) Setting::get('rag.daily_limit');
        if (! DailyUsage::tryConsume($user, $dailyLimit)) {
            return response()->json(['message' => "Bạn đã hết {$dailyLimit} lượt AI hôm nay."], 429);
        }

        try {
            $summary = $ai->summarize($document->course->name, $document->id, $document->original_name);
            if (trim($summary) === '') {
                throw new RuntimeException('Gemini không trả về nội dung tóm tắt, hãy thử lại.');
            }
            $document->update(['summary' => $summary]);
        } catch (Throwable $e) {
            DailyUsage::refund($user);
            report($e);

            return response()->json(['message' => AiServiceClient::reason($e)], 502);
        }

        return response()->json(['summary' => $summary, 'cached' => false]);
    }
}
