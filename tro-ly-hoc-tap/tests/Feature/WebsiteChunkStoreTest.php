<?php

namespace Tests\Feature;

use App\Models\Chunk;
use App\Models\Course;
use App\Models\Document;
use App\Models\User;
use App\Services\AiServiceClient;
use App\Services\ChunkStore;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\Middleware;
use GuzzleHttp\Psr7\Response;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\URL;
use Tests\TestCase;

/** CHUNK_STORE=website: website tự lưu và tự tìm đoạn, AI Service không đụng tới CSDL (InfinityFree). */
class WebsiteChunkStoreTest extends TestCase
{
    use RefreshDatabase;

    private Course $course;

    private array $sent = [];

    protected function setUp(): void
    {
        parent::setUp();
        config(['services.ai.chunk_store' => 'website']);
        $this->course = Course::create(['code' => 'CTDL', 'name' => 'Cấu trúc dữ liệu']);
    }

    private function ai(Response ...$responses): AiServiceClient
    {
        $this->sent = [];

        return new AiServiceClient(app(ChunkStore::class), Middleware::history($this->sent)(new MockHandler($responses)));
    }

    private function body(int $i): array
    {
        return json_decode((string) $this->sent[$i]['request']->getBody(), true);
    }

    private function pack(array $vector): string
    {
        return base64_encode(pack('g*', ...$vector));
    }

    private function document(string $name): Document
    {
        return Document::create(['course_id' => $this->course->id, 'original_name' => $name, 'file_path' => 'x', 'file_type' => 'txt',
            'file_hash' => hash('sha256', $name), 'status' => 'ready'])->refresh();
    }

    /** @param array<string, array> $chunks nội dung => vector */
    private function ingested(array $chunks, ?int $claimed = null): Response
    {
        $lines = [json_encode(['num_chunks' => $claimed ?? count($chunks), 'model' => 'm1'])];
        foreach ($chunks as $content => $vector) {
            $lines[] = json_encode(['chunk_index' => count($lines) - 1, 'page' => 3, 'section' => 'Chương 1', 'content' => $content,
                'token_count' => 5, 'vector' => $this->pack($vector)], JSON_UNESCAPED_UNICODE);
        }

        return new Response(200, [], implode("\n", $lines)."\n");
    }

    private function query(array $vector): Response
    {
        return new Response(200, [], json_encode(['query' => 'câu đã viết lại', 'model' => 'm1', 'vector' => $this->pack($vector), 'min_score' => 0]));
    }

    public function test_ingest_saves_chunks_and_replaces_the_old_ones(): void
    {
        $doc = $this->document('a.txt');
        $ai = $this->ai($this->ingested(['Bản cũ' => [1, 0]]), $this->ingested(['Đoạn một' => [1, 0], 'Đoạn hai' => [0, 1]]), $this->ingested(['Thiếu' => [1, 0]], 2));
        $this->assertSame(1, $ai->ingest($doc->id, $this->course->id, 'x', 'a.txt'));
        $this->assertSame(2, $ai->ingest($doc->id, $this->course->id, 'x', 'a.txt'));
        $this->assertStringContainsString('false', (string) $this->sent[0]['request']->getBody());

        try {
            $ai->ingest($doc->id, $this->course->id, 'x', 'a.txt');
            $this->fail('Dữ liệu bị thiếu phải báo lỗi');
        } catch (\RuntimeException) {
        }
        $this->assertSame(['Đoạn một', 'Đoạn hai'], Chunk::orderBy('id')->pluck('content')->all());
        $this->assertSame(2, DB::table('chunk_vectors')->count());
        $this->assertSame([0.0, 1.0], array_values(unpack('g*', DB::table('chunk_vectors')->orderByDesc('chunk_id')->value('vector'))));
    }

    public function test_question_is_sent_with_the_closest_visible_chunks(): void
    {
        [$a, $b, $hidden] = [$this->document('a.txt'), $this->document('b.txt'), $this->document('an.txt')];
        $ai = $this->ai($this->ingested(['Danh sách liên kết' => [0, 1]]), $this->ingested(['Quick Sort' => [1, 0], 'Merge Sort' => [0.8, 0.6]]),
            $this->ingested(['Đáp án thi' => [1, 0]]), $this->query([1, 0]), new Response(200, [], 'event: done'));
        $ai->ingest($a->id, $this->course->id, 'x', 'a.txt');
        $ai->ingest($b->id, $this->course->id, 'x', 'b.txt');
        $ai->ingest($hidden->id, $this->course->id, 'x', 'an.txt');
        $hidden->update(['is_active' => false]);

        $ai->chatStream(['course_id' => $this->course->id, 'question' => 'Nó là gì?', 'history' => [['role' => 'user', 'content' => 'Sắp xếp']], 'top_k' => 10, 'top_n' => 2]);

        $this->assertSame('Sắp xếp', $this->body(3)['history'][0]['content']);
        $sent = $this->body(4);
        $this->assertSame('câu đã viết lại', $sent['query']);
        $this->assertSame(['Quick Sort', 'Merge Sort'], array_column($sent['chunks'], 'content'));
        $this->assertSame(['b.txt', 3, 'Chương 1'], [$sent['chunks'][0]['file'], $sent['chunks'][0]['page'], $sent['chunks'][0]['section']]);
        $this->assertGreaterThan($sent['chunks'][1]['score'], $sent['chunks'][0]['score']);
    }

    public function test_keyword_search_finds_an_exact_term_far_from_the_question_vector(): void
    {
        if (DB::getDriverName() !== 'mysql') {
            $this->markTestSkipped('FULLTEXT chỉ có trên MySQL.');
        }
        $doc = $this->document('a.txt');
        $this->ai($this->ingested(['Dijkstra tìm đường đi ngắn nhất' => [0, 1], 'Quick Sort' => [1, 0], 'Merge Sort' => [0.9, 0.1]]))
            ->ingest($doc->id, $this->course->id, 'x', 'a.txt');
        DB::commit(); // InnoDB chỉ đưa dòng đã commit vào chỉ mục FULLTEXT
        try {
            $found = app(ChunkStore::class)->search($this->course->id, 'thuật toán "Dijkstra" (+đồ thị)?', $this->pack([1, 0]), 'm1', 2, 3);
            $this->assertContains('Dijkstra tìm đường đi ngắn nhất', array_column($found, 'content'));
        } finally {
            $this->course->delete();
            DB::beginTransaction();
        }
    }

    public function test_quiz_suggestions_and_summary_carry_their_chunks(): void
    {
        [$a, $b] = [$this->document('a.txt'), $this->document('b.txt')];
        $ok = fn (array $json) => new Response(200, [], json_encode($json));
        $ai = $this->ai($this->ingested(['Của A' => [1, 0]]), $this->ingested(array_combine(array_map(fn ($i) => "Của B $i", range(0, 39)), array_fill(0, 40, [0, 1]))),
            $this->query([1, 0]), $ok(['questions' => ['x']]), $ok(['questions' => ['x']]), $ok(['questions' => ['?']]), $ok(['summary' => 'Tóm tắt']), $ok(['status' => 'ok', 'embed_key' => 'm1', 'vector_store' => 'none']));
        $ai->ingest($a->id, $this->course->id, 'x', 'a.txt');
        $ai->ingest($b->id, $this->course->id, 'x', 'b.txt');

        // Chủ đề giống tài liệu A nhưng người dùng chọn tài liệu B
        $ai->quiz($this->course->id, 'CTDL', 5, 'easy', [$b->id], 'chủ đề');
        $this->assertSame([$b->id], array_values(array_unique(array_column($this->body(3)['chunks'], 'document_id'))));
        $ai->quiz($this->course->id, 'CTDL');
        $this->assertCount(18, $this->body(4)['chunks']);
        $this->assertSame('Của A', $this->body(4)['chunks'][0]['content']);

        $id = Chunk::where('content', 'Của A')->value('id');
        $this->assertSame(['?'], $ai->suggest('CTDL', 'hỏi', [$id]));
        $this->assertSame('Của A', $this->body(5)['chunks'][0]['content']);
        $this->assertSame('Tóm tắt', $ai->summarize('CTDL', $b->id, 'b.txt'));
        $this->assertCount(25, $this->body(6)['chunks']);

        $health = $ai->health();
        $this->assertSame(['mysql', 41, 41, true], [$health['vector_store'], $health['vectors'], $health['db_chunks'], $health['in_sync']]);

        $ai->deleteDocument($b->id); // không gọi AI Service: hàng đợi phản hồi giả đã hết, gọi là lỗi
        $b->delete();
        $this->assertSame(1, DB::table('chunk_vectors')->count());
        $this->assertSame([], $this->ai()->quiz(Course::create(['code' => 'RONG', 'name' => 'Rỗng'])->id, 'Rỗng'));
    }

    public function test_course_can_be_deleted_while_the_ai_service_is_off(): void
    {
        $this->document('a.txt');
        config(['services.ai.url' => 'http://127.0.0.1:9']);
        $this->actingAs(User::factory()->create(['role' => 'admin']))
            ->delete(route('admin.courses.destroy', $this->course))->assertSessionHasNoErrors();
        $this->assertModelMissing($this->course);
    }

    public function test_verification_link_survives_the_extra_parameter_added_by_the_host(): void
    {
        $user = User::factory()->unverified()->create();
        $link = URL::temporarySignedRoute('verification.verify', now()->addHour(), ['id' => $user->id, 'hash' => sha1($user->email)]);
        $this->actingAs($user)->get($link.'&i=1');
        $this->assertTrue($user->fresh()->hasVerifiedEmail());
        $this->actingAs($user)->get($link.'&x=1')->assertForbidden();
    }
}
