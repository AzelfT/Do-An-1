<?php

namespace App\Services;

use GuzzleHttp\Client;
use Psr\Http\Message\StreamInterface;

/**
 * Gọi AI Service (Python FastAPI) qua HTTP nội bộ.
 * Mọi yêu cầu đều kèm header X-Internal-Key; trình duyệt không gọi trực tiếp service này.
 */
class AiServiceClient
{
    private Client $http;

    public function __construct()
    {
        $this->http = new Client([
            'base_uri' => rtrim(config('services.ai.url'), '/').'/',
            'timeout' => (int) config('services.ai.timeout'),
            'headers' => ['X-Internal-Key' => (string) config('services.ai.key'), 'Accept' => 'application/json'],
        ]);
    }

    /** Nạp một tài liệu: trích xuất, chia đoạn, tạo embedding. Trả về số chunk. */
    public function ingest(int $documentId, int $courseId, string $absolutePath, string $fileName): int
    {
        $res = $this->http->post('ingest', ['json' => [
            'document_id' => $documentId,
            'course_id' => $courseId,
            'file_path' => $absolutePath,
            'file_name' => $fileName,
        ]]);

        return (int) json_decode((string) $res->getBody(), true)['num_chunks'];
    }

    /** Xóa vector của tài liệu trong ChromaDB. */
    public function deleteDocument(int $documentId): void
    {
        $this->http->delete("documents/{$documentId}");
    }

    /** Gửi câu hỏi, nhận về luồng SSE (token, sources, done). */
    public function chatStream(array $payload): StreamInterface
    {
        $res = $this->http->post('chat', [
            'json' => $payload,
            'stream' => true,
            'headers' => ['Accept' => 'text/event-stream'],
        ]);

        return $res->getBody();
    }

    public function health(): array
    {
        return json_decode((string) $this->http->get('health', ['timeout' => 5])->getBody(), true);
    }
}
