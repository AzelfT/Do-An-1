<?php

namespace App\Http\Controllers;

use App\Jobs\IndexDocumentJob;
use App\Models\Course;
use App\Models\Document;
use App\Services\AiServiceClient;
use App\Services\DocumentStorage;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Throwable;

class DocumentController extends Controller
{
    /** Trang quản lý tài liệu: chọn môn, tìm kiếm, danh sách tài liệu và trạng thái. */
    public function index(Request $request, ?Course $course = null)
    {
        $courses = $request->user()->teachingCourses();
        $course ??= $courses->first();
        if ($course) {
            abort_unless($request->user()->teaches($course), 403);
        }

        $search = trim((string) $request->query('q', ''));
        $documents = $course
            ? $course->documents()
                ->with('uploader')
                ->when($search !== '', fn ($q) => $q->where(function ($sub) use ($search) {
                    $sub->where('original_name', 'like', "%{$search}%")
                        ->orWhere('chapter', 'like', "%{$search}%");
                }))
                ->latest()
                ->get()
            : collect();

        $totals = $course ? [
            'count' => $course->documents()->count(),
            'ready' => $course->documents()->where('status', 'ready')->where('is_active', true)->count(),
            'chunks' => (int) $course->documents()->where('is_active', true)->sum('num_chunks'),
        ] : ['count' => 0, 'ready' => 0, 'chunks' => 0];

        return view('documents.index', [
            'courses' => $courses,
            'course' => $course,
            'documents' => $documents,
            'search' => $search,
            'totals' => $totals,
        ]);
    }

    /** JSON trạng thái để giao diện hỏi lại mỗi 3 giây (kèm số liệu thẻ tổng quan). */
    public function status(Request $request, Course $course)
    {
        abort_unless($request->user()->teaches($course), 403);

        $docs = $course->documents()->get(['id', 'status', 'is_active', 'num_chunks', 'error_message']);

        return response()->json($docs);
    }

    public function store(Request $request, Course $course, DocumentStorage $files)
    {
        abort_unless($request->user()->teaches($course), 403);
        $maxMb = config('services.ai.max_upload_mb');
        $request->validate([
            'file' => 'required|file|max:'.($maxMb * 1024).'|mimes:pdf,docx,pptx,txt,md',
            'chapter' => 'nullable|string|max:120',
        ], ['file.mimes' => 'Chỉ hỗ trợ PDF, DOCX, PPTX, TXT, MD.', 'file.max' => "File tối đa {$maxMb} MB."]);

        $file = $request->file('file');
        $hash = hash_file('sha256', $file->getRealPath());
        $existing = $course->documents()->where('file_hash', $hash)->first();
        if ($existing) {
            if ($existing->status === 'failed') {
                $existing->update(['status' => 'pending', 'error_message' => null]);
                IndexDocumentJob::dispatch($existing);

                return redirect()->route('documents.index', $course)->with('status', 'Tài liệu này từng xử lý lỗi, hệ thống đang xử lý lại.');
            }

            return back()->withErrors(['file' => 'Tài liệu này đã có trong môn học. Hãy xóa bản cũ hoặc bấm "Xử lý lại".']);
        }

        $ext = strtolower($file->getClientOriginalExtension());
        $document = DB::transaction(function () use ($course, $request, $file, $files, $hash, $ext) {
            $doc = $course->documents()->create([
                'uploaded_by' => $request->user()->id,
                'original_name' => $file->getClientOriginalName(),
                'chapter' => trim((string) $request->input('chapter')) ?: null,
                'file_path' => $files->path($course, $hash, $ext),
                'file_type' => $ext,
                'file_size' => (int) $file->getSize(),
                'file_hash' => $hash,
                'is_active' => true,
            ]);
            $files->put($doc, $file);

            return $doc;
        });

        IndexDocumentJob::dispatch($document);

        // Không có hàng đợi (mo-app.bat, hosting) thì tới đây đã xử lý xong; lỗi thì bảng tài liệu hiện lý do
        return redirect()->route('documents.index', $course)->with('status', match ($document->refresh()->status) {
            'ready' => 'Đã tải lên, sinh viên hỏi được ngay.',
            'failed' => 'Đã tải lên nhưng chưa xử lý được, xem lý do ở bảng bên dưới.',
            default => 'Đã tải lên, tài liệu đang được xử lý.',
        });
    }

    /** Ẩn/hiện tài liệu tạm thời mà không cần xóa khỏi hệ thống. */
    public function toggle(Request $request, Document $document)
    {
        abort_unless($request->user()->teaches($document->course), 403);
        $document->update(['is_active' => ! $document->is_active]);

        return back()->with('status', $document->is_active ? 'Đã hiển thị lại tài liệu cho sinh viên.' : 'Đã tạm ẩn tài liệu khỏi hỏi đáp và danh sách học tập.');
    }

    /** Tải xuống file gốc (giảng viên/admin mọi tài liệu; sinh viên chỉ tài liệu đang hiển thị & sẵn sàng). */
    public function download(Request $request, Document $document, DocumentStorage $files)
    {
        $user = $request->user();
        if (! $user->teaches($document->course)) {
            abort_unless($user->canAccessCourse($document->course) && $document->is_active && $document->status === 'ready', 403);
        }

        try {
            $content = $files->read($document);
        } catch (Throwable $e) {
            return back()->withErrors(['file' => $e->getMessage()]);
        }

        $safeName = str_replace(['"', "\r", "\n"], '', $document->original_name);
        $headers = [
            'Content-Type' => 'application/octet-stream',
            'Content-Disposition' => 'attachment; filename="'.$safeName.'"; filename*=UTF-8\'\''.rawurlencode($document->original_name),
        ];

        if (is_resource($content)) {
            return response()->stream(function () use ($content) {
                fpassthru($content);
                fclose($content);
            }, 200, $headers);
        }

        return response($content, 200, $headers);
    }

    public function reindex(Request $request, Document $document)
    {
        abort_unless($request->user()->teaches($document->course), 403);
        if ($document->isBusy()) {
            return back()->withErrors(['file' => 'Tài liệu đang được xử lý, hãy đợi xong rồi thử lại.']);
        }
        // Đoạn cũ vẫn dùng được cho tới khi AI Service tạo xong đoạn mới
        $document->update(['status' => 'pending', 'error_message' => null, 'summary' => null]);
        IndexDocumentJob::dispatch($document);

        return back()->with('status', 'Đã đưa tài liệu vào hàng đợi xử lý lại.');
    }

    public function destroy(Request $request, Document $document, AiServiceClient $ai, DocumentStorage $files)
    {
        abort_unless($request->user()->teaches($document->course), 403);
        $warning = null;
        try {
            $ai->deleteDocument($document->id);
        } catch (Throwable $e) {
            report($e);
            if (! $request->boolean('force')) {
                return back()->withErrors(['file' => 'Chưa xóa được vì AI Service chưa chạy nên không dọn được dữ liệu tìm kiếm. Hãy bật AI Service rồi xóa lại.'])
                    ->with('forceDelete', route('documents.destroy', $document));
            }
            $warning = 'Đã xóa tài liệu trong CSDL nhưng AI Service chưa chạy nên vector cũ cần dọn sau.';
        }
        $files->delete($document);
        $document->delete();

        return back()->with('status', $warning ?? 'Đã xóa tài liệu.');
    }
}
