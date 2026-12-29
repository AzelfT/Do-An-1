<?php

namespace App\Jobs;

use App\Models\Document;
use App\Services\AiServiceClient;
use App\Services\DocumentStorage;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Throwable;

/** Nạp tài liệu chạy nền: Queue Worker gọi AI Service POST /ingest. */
class IndexDocumentJob implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public int $timeout = 900;

    public function __construct(public Document $document) {}

    public function handle(AiServiceClient $ai, DocumentStorage $files): void
    {
        $doc = $this->document;
        $doc->update(['status' => 'processing', 'error_message' => null]);

        try {
            $count = $ai->ingest($doc->id, $doc->course_id, $files->read($doc), $doc->original_name);
            $doc->update(['status' => 'ready', 'num_chunks' => $count]);
        } catch (Throwable $e) {
            $doc->update(['status' => 'failed', 'error_message' => mb_substr(AiServiceClient::reason($e), 0, 1000)]);
        }
    }
}
