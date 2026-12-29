<?php

namespace App\Services;

use GuzzleHttp\Client;
use GuzzleHttp\Exception\ConnectException;
use GuzzleHttp\Exception\RequestException;
use GuzzleHttp\HandlerStack;
use Psr\Http\Message\StreamInterface;
use RuntimeException;
use Throwable;

/**
 * Gọi AI Service (Python FastAPI) qua HTTP nội bộ.
 * Mọi yêu cầu đều kèm header X-Internal-Key; trình duyệt không gọi trực tiếp service này.
 * CHUNK_STORE=website: AI Service không nối được CSDL nên lớp này tự lưu, tự tìm đoạn (ChunkStore) rồi gửi kèm yêu cầu.
 */
class AiServiceClient
{
    private Client $http;

    public function __construct(private ChunkStore $chunks, ?callable $handler = null)
    {
        $this->http = new Client([
            'handler' => HandlerStack::create($handler),
            'base_uri' => rtrim(config('services.ai.url'), '/').'/',
            'timeout' => (int) config('services.ai.timeout'),
            'headers' => ['X-Internal-Key' => (string) config('services.ai.key'), 'Accept' => 'application/json'],
        ]);
    }

    private function ownsChunks(): bool
    {
        return config('services.ai.chunk_store') === 'website';
    }

    /** Câu hỏi độc lập kèm vector, dùng khi website tự tìm đoạn. */
    private function query(string $question, array $history = []): array
    {
        $res = $this->http->post('query', ['json' => ['question' => $question, 'history' => $history], 'timeout' => 90]);

        return json_decode((string) $res->getBody(), true);
    }

    private function find(int $courseId, array $q, int $topK, int $topN): array
    {
        return $this->chunks->search($courseId, $q['query'], $q['vector'], $q['model'], $topK, $topN, (float) ($q['min_score'] ?? 0));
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
            ['name' => 'store', 'contents' => $this->ownsChunks() ? 'false' : 'true'],
            ['name' => 'file', 'contents' => $content, 'filename' => $fileName],
        ]]);
        if (! $this->ownsChunks()) {
            return (int) json_decode((string) $res->getBody(), true)['num_chunks'];
        }

        // Dòng đầu là thông tin chung, mỗi dòng sau là một đoạn kèm vector
        $lines = array_map(fn ($line) => json_decode($line, true), explode("\n", trim((string) $res->getBody())));
        $head = array_shift($lines);
        if (! $head || count(array_filter($lines)) !== $head['num_chunks']) {
            throw new RuntimeException('Dữ liệu AI Service trả về bị thiếu, hãy bấm "Xử lý lại".');
        }

        return $this->chunks->replace($documentId, $courseId, $head['model'], $lines);
    }

    /** Xóa vector của tài liệu trong ChromaDB. */
    public function deleteDocument(int $documentId): void
    {
        if ($this->ownsChunks()) {
            return; // vector nằm trong CSDL của website, tự xóa theo tài liệu nhờ khóa ngoại
        }
        $this->http->delete("documents/{$documentId}");
    }

    /** Gửi câu hỏi, nhận về luồng SSE (token, sources, done). */
    public function chatStream(array $payload): StreamInterface
    {
        if ($this->ownsChunks()) {
            $started = microtime(true);
            $q = $this->query($payload['question'], $payload['history']);
            $payload['query'] = $q['query'];
            $payload['chunks'] = $this->find($payload['course_id'], $q, (int) $payload['top_k'], (int) $payload['top_n']);
            $payload['elapsed_ms'] = (int) ((microtime(true) - $started) * 1000);
        }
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
        ] + ($this->ownsChunks() ? ['chunks' => $this->chunks->byIds($chunkIds)] : []), 'timeout' => 60]);

        return json_decode((string) $res->getBody(), true)['questions'] ?? [];
    }

    /** Sinh bộ câu hỏi trắc nghiệm 4 lựa chọn từ tài liệu môn học. */
    public function quiz(int $courseId, string $courseName, int $numQuestions = 5, string $difficulty = 'medium', ?array $documentIds = null, string $topic = ''): array
    {
        $payload = [
            'course_id' => $courseId,
            'course_name' => $courseName,
            'num_questions' => $numQuestions,
            'difficulty' => $difficulty,
            'topic' => $topic,
        ];
        if (! empty($documentIds)) {
            $payload['document_ids'] = array_values(array_map('intval', $documentIds));
        }
        if ($this->ownsChunks()) {
            $chunks = $topic === '' ? [] : $this->find($courseId, $this->query($topic), 20, 10);
            if (! empty($documentIds)) {
                $chunks = array_values(array_filter($chunks, fn ($c) => in_array($c['document_id'], $documentIds)));
            }
            $payload['chunks'] = $chunks ?: $this->chunks->spread($courseId, $documentIds, 18);
            if (! $payload['chunks']) {
                return [];
            }
        }
        $res = $this->http->post('quiz', ['json' => $payload, 'timeout' => 90]);

        return json_decode((string) $res->getBody(), true)['questions'] ?? [];
    }

    /** Tóm tắt nội dung một tài liệu đã lập chỉ mục. */
    public function summarize(string $courseName, int $documentId, string $documentName): string
    {
        $res = $this->http->post('summarize', ['json' => [
            'course_name' => $courseName,
            'document_id' => $documentId,
            'document_name' => $documentName,
        ] + ($this->ownsChunks() ? ['chunks' => $this->chunks->ofDocument($documentId, 25)] : []), 'timeout' => 90]);

        return (string) (json_decode((string) $res->getBody(), true)['summary'] ?? '');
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
        // AI Service đặt trên mạng cần vài giây để khởi động lại sau một lúc không ai dùng
        $health = json_decode((string) $this->http->get('health', ['timeout' => $this->ownsChunks() ? 30 : 5])->getBody(), true);

        return $this->ownsChunks() ? $this->chunks->stats($health['embed_key'] ?? '') + $health : $health;
    }
}
