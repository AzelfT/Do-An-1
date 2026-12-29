<?php

namespace Tests\Feature;

use App\Models\Chunk;
use App\Models\Conversation;
use App\Models\Course;
use App\Models\DailyUsage;
use App\Models\Document;
use App\Models\Message;
use App\Models\MessageSource;
use App\Models\User;
use App\Services\AiServiceClient;
use GuzzleHttp\Psr7\Utils;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Mockery\MockInterface;
use Tests\TestCase;

/** Luồng hỏi đáp và tài liệu với AI Service giả lập. */
class ChatFlowTest extends TestCase
{
    use RefreshDatabase;

    private Course $course;

    private User $student;

    private User $lecturer;

    private Document $document;

    protected function setUp(): void
    {
        parent::setUp();
        $this->course = Course::create(['code' => 'CTDL', 'name' => 'Cấu trúc dữ liệu']);
        $this->student = User::factory()->create(['role' => 'student']);
        $this->lecturer = User::factory()->create(['role' => 'lecturer']);
        $this->course->users()->attach($this->student->id, ['role_in_course' => 'student']);
        $this->course->users()->attach($this->lecturer->id, ['role_in_course' => 'lecturer']);
        $this->document = Document::create([
            'course_id' => $this->course->id, 'uploaded_by' => $this->lecturer->id, 'original_name' => 'chuong3.pdf',
            'file_path' => 'documents/1/x.pdf', 'file_type' => 'pdf', 'file_hash' => str_repeat('a', 64), 'status' => 'ready',
        ]);
    }

    private function chunk(string $content = 'Quick Sort trung bình O(n log n).'): Chunk
    {
        return Chunk::create(['document_id' => $this->document->id, 'course_id' => $this->course->id,
            'chunk_index' => 0, 'page' => 7, 'section' => 'Chương 3', 'content' => $content]);
    }

    private function ask(array $events): string
    {
        $sse = collect($events)->map(fn ($e) => "event: {$e[0]}\ndata: ".json_encode($e[1], JSON_UNESCAPED_UNICODE)."\n\n")->implode('');
        $this->mock(AiServiceClient::class, fn (MockInterface $m) => $m->shouldReceive('chatStream')->once()->andReturn(Utils::streamFor($sse)));
        $conversation = Conversation::create(['user_id' => $this->student->id, 'course_id' => $this->course->id, 'title' => 'Hội thoại mới']);
        $response = $this->actingAs($this->student)->post("/conversations/{$conversation->id}/messages", ['content' => 'Độ phức tạp Quick Sort?']);
        $body = '';
        ob_start(function ($chunk) use (&$body) {
            $body .= $chunk;

            return '';
        });
        $response->baseResponse->sendContent();
        ob_end_flush();

        return $body;
    }

    public function test_answer_is_saved_with_the_quoted_source_text(): void
    {
        $chunk = $this->chunk();
        $body = $this->ask([
            ['sources', [['rank' => 1, 'chunk_id' => $chunk->id, 'file' => 'chuong3.pdf', 'page' => 7, 'section' => 'Chương 3', 'score' => 0.5]]],
            ['token', ['text' => 'O(n log n) [1].']],
            ['quotes', [['rank' => 1, 'chunk_id' => $chunk->id, 'quote' => 'Quick Sort trung bình O(n log n).']]],
            ['done', ['answered' => true, 'rewritten_query' => 'Độ phức tạp Quick Sort?', 'latency_ms' => 1200, 'tokens_used' => 90]],
        ]);

        $this->assertStringContainsString('event: quotes', $body);
        $this->assertStringContainsString('"title":"Độ phức tạp Quick Sort?"', $body);
        $this->assertDatabaseHas('message_sources', ['chunk_id' => $chunk->id, 'file_name' => 'chuong3.pdf', 'page' => 7,
            'quote' => 'Quick Sort trung bình O(n log n).']);
        $this->assertSame(1, DailyUsage::today($this->student));

        // xử lý lại tài liệu (đoạn cũ bị thay) thì câu trả lời cũ vẫn còn trích đoạn
        $chunk->delete();
        $source = MessageSource::first();
        $this->assertNull($source->chunk_id);
        $this->assertSame('Quick Sort trung bình O(n log n).', $source->quote);
    }

    public function test_failed_answer_is_not_saved(): void
    {
        $this->ask([['error', ['message' => 'AI Service lỗi']]]);

        $this->assertSame(0, Message::where('role', 'assistant')->count());
    }

    public function test_review_questions_come_from_cited_chunks_and_count_as_a_question(): void
    {
        [$cited, $unused] = [$this->chunk(), $this->chunk('Đoạn không được trích.')];
        $conversation = Conversation::create(['user_id' => $this->student->id, 'course_id' => $this->course->id, 'title' => 'x']);
        $message = $conversation->messages()->create(['role' => 'assistant', 'content' => 'A [1].', 'rewritten_query' => 'Q?']);
        $message->sources()->create(['chunk_id' => $cited->id, 'rank' => 1, 'quote' => 'q']);
        $message->sources()->create(['chunk_id' => $unused->id, 'rank' => 2]);
        $this->mock(AiServiceClient::class, fn (MockInterface $m) => $m->shouldReceive('suggest')->once()
            ->with('Cấu trúc dữ liệu', 'Q?', [$cited->id])->andReturn(['Câu 1?', 'Câu 2?']));

        $this->actingAs($this->lecturer)->postJson("/messages/{$message->id}/suggestions")->assertForbidden();
        $this->actingAs($this->student)->postJson("/messages/{$message->id}/suggestions")->assertOk()
            ->assertJson(['questions' => ['Câu 1?', 'Câu 2?']]);
        $this->assertSame(1, DailyUsage::today($this->student));
    }

    public function test_upload_is_indexed_from_disk_or_from_the_database(): void
    {
        Storage::fake('local');
        foreach (['disk', 'database'] as $mode) {
            config(['services.ai.document_storage' => $mode]);
            $received = null;
            $this->mock(AiServiceClient::class, function (MockInterface $m) use (&$received) {
                $m->shouldReceive('ingest')->once()->andReturnUsing(function ($id, $courseId, $content) use (&$received) {
                    $received = is_resource($content) ? stream_get_contents($content) : $content;

                    return 3;
                });
            });
            $file = UploadedFile::fake()->createWithContent("bai-{$mode}.txt", "Nội dung bài {$mode}");

            $this->actingAs($this->lecturer)->post("/courses/{$this->course->id}/documents", ['file' => $file])->assertSessionHasNoErrors();

            $document = Document::where('original_name', "bai-{$mode}.txt")->first();
            $this->assertNull($document->error_message);
            $this->assertSame("Nội dung bài {$mode}", $received);
            $this->assertSame(['ready', 3], [$document->status, $document->num_chunks]);
        }
        $this->assertSame(1, DB::table('document_files')->count());
    }

    public function test_deleting_a_course_also_cleans_vectors_and_files(): void
    {
        Storage::fake('local')->put($this->document->file_path, 'x');
        $this->chunk();
        $this->mock(AiServiceClient::class, function (MockInterface $m) {
            $m->shouldReceive('health')->once()->andReturn(['status' => 'ok']);
            $m->shouldReceive('deleteDocument')->once()->with($this->document->id);
        });

        $this->actingAs(User::factory()->create(['role' => 'admin']))->delete("/admin/courses/{$this->course->id}")->assertSessionHasNoErrors();

        $this->assertDatabaseCount('courses', 0);
        $this->assertDatabaseCount('chunks', 0);
        Storage::disk('local')->assertMissing($this->document->file_path);
    }

    public function test_lecturer_who_uploaded_documents_can_be_deleted(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $this->actingAs($admin)->delete("/admin/users/{$this->lecturer->id}")->assertSessionHasNoErrors();

        $this->assertNull($this->document->fresh()->uploaded_by);
        $this->actingAs($admin)->get("/documents/{$this->course->id}")->assertOk()->assertSee('Tài khoản đã xóa');
    }
}
