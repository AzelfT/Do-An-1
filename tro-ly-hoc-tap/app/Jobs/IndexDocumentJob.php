<?php

namespace App\Jobs;

use App\Models\Document;
use App\Services\AiServiceClient;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Storage;
use Throwable;

/** Nạp tài liệu chạy nền: Queue Worker gọi AI Service POST /ingest. */
class IndexDocumentJob implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public int $timeout = 900;

    public function __construct(public Document $document) {}

    public function handle(AiServiceClient $ai): void
    {
        $doc = $this->document;
        $doc->update(['status' => 'processing', 'error_message' => null]);

        try {
            $count = $ai->ingest($doc->id, $doc->course_id, Storage::disk('local')->path($doc->file_path), $doc->original_name);
            $doc->update(['status' => 'ready', 'num_chunks' => $count]);
        } catch (Throwable $e) {
            $doc->update(['status' => 'failed', 'error_message' => mb_substr($e->getMessage(), 0, 1000)]);
        }
    }
}
