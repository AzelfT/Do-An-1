<?php

namespace App\Services;

use App\Models\Document;
use Illuminate\Database\Query\Builder;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

/**
 * Lưu và tìm đoạn tài liệu ngay trong CSDL của website, dùng khi CSDL không cho AI Service nối vào
 * (CHUNK_STORE=website, ví dụ InfinityFree). Cách tìm giống AI Service: theo nghĩa + theo từ khóa, trộn bằng RRF.
 */
class ChunkStore
{
    /** Ghi đoạn mới rồi mới xóa đoạn cũ, tất cả trong một transaction. Trả về số đoạn. */
    public function replace(int $documentId, int $courseId, string $model, array $chunks): int
    {
        return DB::transaction(function () use ($documentId, $courseId, $model, $chunks) {
            $old = DB::table('chunks')->where('document_id', $documentId)->pluck('id');
            foreach (array_chunk($chunks, 50) as $batch) {
                $vectors = [];
                foreach ($batch as $c) {
                    $id = DB::table('chunks')->insertGetId([
                        'document_id' => $documentId,
                        'course_id' => $courseId,
                        'chunk_index' => $c['chunk_index'],
                        'page' => $c['page'],
                        'section' => $c['section'],
                        'content' => $c['content'],
                        'token_count' => min($c['token_count'], 65535),
                        'created_at' => now(),
                    ]);
                    $vectors[] = ['chunk_id' => $id, 'document_id' => $documentId, 'course_id' => $courseId,
                        'model' => $model, 'vector' => base64_decode($c['vector'])];
                }
                DB::table('chunk_vectors')->insert($vectors);
            }
            foreach ($old->chunk(500) as $ids) {
                DB::table('chunks')->whereIn('id', $ids)->delete(); // vector tự xóa theo khóa ngoại
            }

            return count($chunks);
        });
    }

    /** Tìm lai trong các tài liệu đang hiển thị của môn. $vector là float32 mã hóa base64 do AI Service trả về. */
    public function search(int $courseId, string $query, string $vector, string $model, int $topK, int $topN, float $minScore = 0.0): array
    {
        $scores = [];
        foreach ([$this->byMeaning($courseId, $vector, $model, $topK, $minScore), $this->byKeyword($courseId, $query, $topK)] as $ranks) {
            foreach ($ranks as $pos => $id) {
                $scores[$id] = ($scores[$id] ?? 0) + 1 / (61 + $pos);
            }
        }
        arsort($scores);
        $scores = array_slice($scores, 0, $topN, true);

        return array_map(fn (array $c) => ['score' => $scores[$c['id']]] + $c, $this->byIds(array_keys($scores)));
    }

    /** @return int[] id đoạn theo độ giống giảm dần (vector đã chuẩn hóa nên tích vô hướng = cosine) */
    private function byMeaning(int $courseId, string $vector, string $model, int $limit, float $minScore): array
    {
        $q = unpack('g*', base64_decode($vector));
        $scores = [];
        $rows = DB::table('chunk_vectors as v')->join('documents as d', 'd.id', '=', 'v.document_id')
            ->where('v.course_id', $courseId)->where('v.model', $model)->where('d.is_active', true)
            ->select('v.chunk_id', 'v.vector')->cursor();
        foreach ($rows as $row) {
            $sum = 0.0;
            foreach (unpack('g*', $row->vector) as $i => $x) {
                $sum += $x * $q[$i];
            }
            if ($minScore <= 0 || $sum >= $minScore) {
                $scores[$row->chunk_id] = $sum;
            }
        }
        arsort($scores);

        return array_slice(array_keys($scores), 0, $limit);
    }

    /** @return int[] id đoạn theo điểm FULLTEXT giảm dần */
    private function byKeyword(int $courseId, string $query, int $limit): array
    {
        $words = trim(preg_replace('/[^\p{L}\p{M}\p{N}_]+/u', ' ', $query));
        if ($words === '' || DB::getDriverName() !== 'mysql') { // SQLite (dùng khi chạy test) không có FULLTEXT
            return [];
        }
        $match = 'MATCH(c.content) AGAINST(? IN NATURAL LANGUAGE MODE)';
        try {
            return $this->visible($courseId)->whereRaw($match, [$words])
                ->orderByRaw("$match DESC", [$words])->limit($limit)->pluck('c.id')->all();
        } catch (QueryException $e) {
            report($e); // vẫn còn kết quả tìm theo nghĩa

            return [];
        }
    }

    private function visible(int $courseId): Builder
    {
        return DB::table('chunks as c')->join('documents as d', 'd.id', '=', 'c.document_id')
            ->where('c.course_id', $courseId)->where('d.is_active', true);
    }

    /** Nội dung các đoạn theo đúng thứ tự id truyền vào. */
    public function byIds(array $ids): array
    {
        $rows = DB::table('chunks as c')->join('documents as d', 'd.id', '=', 'c.document_id')->whereIn('c.id', $ids)
            ->get(['c.id', 'c.document_id', 'd.original_name as file', 'c.page', 'c.section', 'c.content'])->keyBy('id');

        return collect($ids)->filter(fn ($id) => $rows->has($id))->map(fn ($id) => (array) $rows[$id])->values()->all();
    }

    /** Các đoạn rải đều từ đầu đến cuối tài liệu của môn, để bộ câu hỏi bao quát nhiều phần. */
    public function spread(int $courseId, ?array $documentIds, int $limit): array
    {
        $ids = $this->visible($courseId)->when($documentIds, fn ($q) => $q->whereIn('c.document_id', $documentIds))
            ->orderBy('c.document_id')->orderBy('c.chunk_index')->pluck('c.id')->all();
        if (count($ids) > $limit) {
            $step = count($ids) / $limit;
            $ids = array_map(fn ($i) => $ids[(int) ($i * $step)], range(0, $limit - 1));
        }

        return $this->byIds($ids);
    }

    /** Các đoạn đầu của một tài liệu, dùng để tóm tắt. */
    public function ofDocument(int $documentId, int $limit): array
    {
        return $this->byIds(DB::table('chunks')->where('document_id', $documentId)->orderBy('chunk_index')->limit($limit)->pluck('id')->all());
    }

    /** Số liệu cho trang Cấu hình, cùng tên khóa với /health của AI Service. */
    public function stats(string $model): array
    {
        $vectors = DB::table('chunk_vectors')->where('model', $model)->count();
        $chunks = DB::table('chunks')->count();

        return ['vector_store' => 'mysql', 'vectors' => $vectors, 'db_chunks' => $chunks,
            'db_ready_docs' => Document::where('status', 'ready')->count(), 'in_sync' => $vectors === $chunks];
    }
}
