<?php

namespace App\Http\Controllers;

use App\Jobs\IndexDocumentJob;
use App\Models\Course;
use App\Models\Document;
use App\Services\AiServiceClient;
use App\Services\DocumentStorage;
use Illuminate\Http\Request;
use Throwable;

class DocumentController extends Controller
{
    /** Trang quản lý tài liệu: chọn môn, danh sách tài liệu và trạng thái. */
    public function index(Request $request, ?Course $course = null)
    {
        $courses = $request->user()->isAdmin()
            ? Course::orderBy('code')->get()
            : $request->user()->courses()->wherePivot('role_in_course', 'lecturer')->orderBy('code')->get();
        $course ??= $courses->first();
        if ($course) {
            abort_unless($request->user()->teaches($course), 403);
        }

        return view('documents.index', [
            'courses' => $courses,
            'course' => $course,
            'documents' => $course ? $course->documents()->with('uploader')->latest()->get() : collect(),
        ]);
    }

    /** JSON trạng thái để giao diện hỏi lại mỗi 3 giây. */
    public function status(Request $request, Course $course)
    {
        abort_unless($request->user()->teaches($course), 403);

        return $course->documents()->get(['id', 'status', 'num_chunks', 'error_message']);
    }

    public function store(Request $request, Course $course, DocumentStorage $files)
    {
        abort_unless($request->user()->teaches($course), 403);
        $maxMb = config('services.ai.max_upload_mb');
        $request->validate([
            'file' => 'required|file|max:'.($maxMb * 1024).'|mimes:pdf,docx,pptx,txt,md',
        ], ['file.mimes' => 'Chỉ hỗ trợ PDF, DOCX, PPTX, TXT, MD.', 'file.max' => "File tối đa {$maxMb} MB."]);

        $file = $request->file('file');
        $hash = hash_file('sha256', $file->getRealPath());
        if ($course->documents()->where('file_hash', $hash)->exists()) {
            return back()->withErrors(['file' => 'Tài liệu này đã có trong môn học. Hãy xóa bản cũ nếu muốn nạp lại.']);
        }

        $ext = strtolower($file->getClientOriginalExtension());
        $document = $course->documents()->create([
            'uploaded_by' => $request->user()->id,
            'original_name' => $file->getClientOriginalName(),
            'file_path' => $files->path($course, $hash, $ext),
            'file_type' => $ext,
            'file_hash' => $hash,
        ]);
        $files->put($document, $file);
        IndexDocumentJob::dispatch($document);

        return redirect()->route('documents.index', $course)->with('status', 'Đã tải lên, tài liệu đang được xử lý.');
    }

    public function reindex(Request $request, Document $document)
    {
        abort_unless($request->user()->teaches($document->course), 403);
        // Đoạn cũ vẫn dùng được cho tới khi AI Service tạo xong đoạn mới
        $document->update(['status' => 'pending', 'error_message' => null]);
        IndexDocumentJob::dispatch($document);

        return back()->with('status', 'Đã đưa tài liệu vào hàng đợi xử lý lại.');
    }

    public function destroy(Request $request, Document $document, AiServiceClient $ai, DocumentStorage $files)
    {
        abort_unless($request->user()->teaches($document->course), 403);
        try {
            $ai->deleteDocument($document->id);
        } catch (Throwable $e) {
            report($e);
            return back()->withErrors(['file' => 'Không xóa được vector vì AI Service chưa chạy.']);
        }
        $files->delete($document);
        $document->delete();

        return back()->with('status', 'Đã xóa tài liệu.');
    }
}
