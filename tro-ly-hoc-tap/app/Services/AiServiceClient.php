<?php

namespace App\Services;

use GuzzleHttp\Client;
use GuzzleHttp\Exception\ConnectException;
use GuzzleHttp\Exception\RequestException;
use Psr\Http\Message\StreamInterface;
use Throwable;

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

    /**
     * Nạp một tài liệu: trích xuất, chia đoạn, tạo embedding. Trả về số chunk.
     *
     * @param  resource|string  $content
     */
    public function ingest(int $documentId, int $courseId, $content, string $fileName): int
    {
        $res = $this->http->post('ingest', ['multipart' => [
            ['name' => 'document_id', 'contents' => (string) $documentId],
            ['name' => 'course_id', 'contents' => (string) $courseId],
            ['name' => 'file', 'contents' => $content, 'filename' => $fileName],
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

    /** Sinh câu hỏi ôn tập từ các đoạn đã dùng để trả lời (FR13). */
    public function suggest(string $courseName, string $question, array $chunkIds): array
    {
        $res = $this->http->post('suggest', ['json' => [
            'course_name' => $courseName,
            'question' => $question,
            'chunk_ids' => $chunkIds,
        ], 'timeout' => 60]);

        return json_decode((string) $res->getBody(), true)['questions'] ?? [];
    }

    /** Lý do lỗi dễ đọc cho giảng viên, thay cho thông báo HTTP thô của Guzzle. */
    public static function reason(Throwable $e): string
    {
        if ($e instanceof ConnectException) {
            return 'Không kết nối được AI Service.';
        }
        if ($e instanceof RequestException && $e->hasResponse()) {
            $detail = json_decode((string) $e->getResponse()->getBody(), true)['detail'] ?? null;
            if (is_string($detail)) {
                return $detail;
            }
        }

        return $e->getMessage();
    }

    public function health(): array
    {
        return json_decode((string) $this->http->get('health', ['timeout' => 5])->getBody(), true);
    }
}
