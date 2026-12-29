<?php

namespace App\Services;

use App\Models\Course;
use App\Models\Document;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * Nơi giữ file gốc của tài liệu. Mặc định là thư mục storage; đặt DOCUMENT_STORAGE=database
 * khi máy chủ không giữ được file giữa các lần chạy (Vercel).
 */
class DocumentStorage
{
    private function inDatabase(): bool
    {
        return config('services.ai.document_storage') === 'database';
    }

    public function path(Course $course, string $hash, string $ext): string
    {
        return "documents/{$course->id}/{$hash}.{$ext}";
    }

    public function put(Document $document, UploadedFile $file): void
    {
        if ($this->inDatabase()) {
            DB::table('document_files')->updateOrInsert(
                ['document_id' => $document->id],
                ['content' => base64_encode($file->getContent())],
            );

            return;
        }
        $file->storeAs(dirname($document->file_path), basename($document->file_path), 'local');
    }

    /** @return resource|string */
    public function read(Document $document)
    {
        if ($this->inDatabase()) {
            $content = DB::table('document_files')->where('document_id', $document->id)->value('content');
        } else {
            $content = Storage::disk('local')->readStream($document->file_path);
        }
        if (! $content) {
            throw new \RuntimeException('Không tìm thấy file gốc của tài liệu, hãy xóa rồi tải lên lại.');
        }

        return is_string($content) ? base64_decode($content) : $content;
    }

    public function delete(Document $document): void
    {
        if (! $this->inDatabase()) {
            Storage::disk('local')->delete($document->file_path); // trong CSDL thì khóa ngoại tự xóa theo
        }
    }
}
