<?php

namespace Tests\Feature;

use App\Models\Bookmark;
use App\Models\Conversation;
use App\Models\Course;
use App\Models\DailyUsage;
use App\Models\Document;
use App\Models\QuizAttempt;
use App\Models\User;
use App\Services\AiServiceClient;
use GuzzleHttp\Psr7\Utils;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Mockery\MockInterface;
use Tests\TestCase;

/** Kiểm thử các tính năng mới: MSSV, giảng viên thêm SV/CSV, học liệu, trắc nghiệm, sổ tay, thông báo, xuất CSV & hoàn lượt. */
class NewFeaturesTest extends TestCase
{
    use RefreshDatabase;

    private Course $course;

    private User $lecturer;

    private User $student;

    private Document $document;

    protected function setUp(): void
    {
        parent::setUp();
        $this->course = Course::create(['code' => 'CTDL', 'name' => 'Cấu trúc dữ liệu']);
        $this->lecturer = User::factory()->create(['role' => 'lecturer']);
        $this->student = User::factory()->create(['role' => 'student', 'student_code' => '22004001']);
        $this->course->users()->attach($this->lecturer->id, ['role_in_course' => 'lecturer']);
        $this->course->users()->attach($this->student->id, ['role_in_course' => 'student']);
        $this->document = Document::create([
            'course_id' => $this->course->id, 'uploaded_by' => $this->lecturer->id,
            'original_name' => 'chuong3.txt', 'chapter' => 'Chương 3',
            'file_path' => 'documents/1/x.txt', 'file_type' => 'txt',
            'file_size' => 128, 'file_hash' => str_repeat('b', 64),
            'status' => 'ready', 'is_active' => true, 'num_chunks' => 2,
        ]);
    }

    public function test_student_can_register_with_student_code(): void
    {
        $this->post('/register', [
            'name' => 'Nguyễn Văn B',
            'student_code' => '22009999',
            'email' => 'b@vlute.edu.vn',
            'password' => 'matkhau123',
            'password_confirmation' => 'matkhau123',
        ])->assertRedirect(route('dashboard', absolute: false));

        $this->assertDatabaseHas('users', ['email' => 'b@vlute.edu.vn', 'student_code' => '22009999']);
    }

    public function test_lecturer_can_enroll_create_and_import_students_in_own_course(): void
    {
        $existing = User::factory()->create(['role' => 'student', 'student_code' => '22004002']);
        $otherCourse = Course::create(['code' => 'CSDL', 'name' => 'Cơ sở dữ liệu']);

        // Giảng viên không được quản lý môn khác
        $this->actingAs($this->lecturer)->get("/members/{$otherCourse->id}")->assertForbidden();

        // Thêm SV có sẵn bằng MSSV
        $this->actingAs($this->lecturer)->post("/courses/{$this->course->id}/students", ['identifier' => '22004002'])
            ->assertSessionHasNoErrors();
        $this->assertTrue($this->course->users()->whereKey($existing->id)->exists());

        // Tạo nhanh SV mới và thêm vào môn
        $this->actingAs($this->lecturer)->post("/courses/{$this->course->id}/students/create", [
            'student_code' => '22004003', 'name' => 'Lê Thị C', 'email' => 'c@tlht.test',
        ])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('users', ['student_code' => '22004003', 'role' => 'student']);

        // Import CSV
        $csv = UploadedFile::fake()->createWithContent('sv.csv', "mssv,ho_ten,email\n22004004,Trần Văn D,d@tlht.test\n");
        $this->actingAs($this->lecturer)->post("/courses/{$this->course->id}/students/import", ['csv' => $csv])
            ->assertSessionHasNoErrors();
        $this->assertDatabaseHas('users', ['student_code' => '22004004', 'email' => 'd@tlht.test']);

        // Gỡ SV khỏi môn
        $this->actingAs($this->lecturer)->delete("/courses/{$this->course->id}/students/{$existing->id}")
            ->assertSessionHasNoErrors();
        $this->assertFalse($this->course->users()->whereKey($existing->id)->exists());
    }

    public function test_student_can_browse_materials_download_and_summarize(): void
    {
        Storage::fake('local')->put($this->document->file_path, 'Nội dung bài học CTDL.');
        $this->actingAs($this->student)->get("/materials/{$this->course->id}")->assertOk()->assertSee('chuong3.txt');
        $this->actingAs($this->student)->get("/documents/{$this->document->id}/download")->assertOk();

        $this->mock(AiServiceClient::class, fn (MockInterface $m) => $m->shouldReceive('summarize')->once()->andReturn("### 1. Ý chính\nQuick Sort"));
        $this->actingAs($this->student)->postJson("/materials/{$this->document->id}/summarize")
            ->assertOk()->assertJson(['cached' => false, 'summary' => "### 1. Ý chính\nQuick Sort"]);

        // Lần sau dùng cache trong DB, không gọi lại AI Service
        $this->actingAs($this->student)->postJson("/materials/{$this->document->id}/summarize")
            ->assertOk()->assertJson(['cached' => true]);

        // Giảng viên ẩn tài liệu thì sinh viên không tải được nữa
        $this->actingAs($this->lecturer)->patch("/documents/{$this->document->id}/toggle")->assertSessionHasNoErrors();
        $this->actingAs($this->student)->get("/documents/{$this->document->id}/download")->assertForbidden();
    }

    public function test_quiz_generate_submit_and_export(): void
    {
        $questions = [
            ['question' => 'Quick Sort trung bình?', 'options' => ['O(n)', 'O(n log n)', 'O(n^2)', 'O(1)'],
                'correct_index' => 1, 'explanation' => 'Chia đôi.', 'source_file' => 'chuong3.txt', 'source_page' => 1],
            ['question' => 'Bubble Sort ổn định?', 'options' => ['Có', 'Không', 'Tùy mảng', 'Không rõ'],
                'correct_index' => 0, 'explanation' => 'Chỉ hoán đổi kề.', 'source_file' => 'chuong3.txt', 'source_page' => 1],
        ];
        $this->mock(AiServiceClient::class, fn (MockInterface $m) => $m->shouldReceive('quiz')->once()->andReturn($questions));

        $this->actingAs($this->student)->post('/quizzes', [
            'course_id' => $this->course->id, 'num_questions' => 3, 'difficulty' => 'medium',
        ])->assertRedirect();

        $quiz = QuizAttempt::firstOrFail();
        $this->actingAs($this->student)->get("/quizzes/{$quiz->id}")->assertOk()->assertSee('Quick Sort trung bình?');

        // Nộp 1 đúng, 1 sai
        $this->actingAs($this->student)->post("/quizzes/{$quiz->id}/submit", ['answers' => [0 => 1, 1 => 2]])
            ->assertRedirect("/quizzes/{$quiz->id}");
        $this->assertSame(1, $quiz->fresh()->score);
        $this->assertSame(50.0, $quiz->fresh()->percentage());

        $this->actingAs($this->student)->get("/quizzes/{$quiz->id}/export")
            ->assertOk()->assertHeader('Content-Type', 'text/markdown; charset=UTF-8');
    }

    public function test_bookmarks_announcements_export_and_analytics_csv(): void
    {
        $conv = Conversation::create(['user_id' => $this->student->id, 'course_id' => $this->course->id, 'title' => 'Ôn thi']);
        $uMsg = $conv->messages()->create(['role' => 'user', 'content' => 'Quick Sort là gì?']);
        $aMsg = $conv->messages()->create(['parent_id' => $uMsg->id, 'role' => 'assistant', 'content' => 'Chia để trị [1].', 'tokens_used' => 120]);

        // Lưu sổ tay & ghi chú
        $this->actingAs($this->student)->postJson("/messages/{$aMsg->id}/bookmark")
            ->assertOk()->assertJson(['bookmarked' => true]);
        $bm = Bookmark::firstOrFail();
        $this->actingAs($this->student)->patch("/bookmarks/{$bm->id}", ['note' => 'Nhớ học kỹ'])->assertSessionHasNoErrors();
        $this->actingAs($this->student)->get('/bookmarks')->assertOk()->assertSee('Nhớ học kỹ');

        // Xuất Markdown hội thoại
        $this->actingAs($this->student)->get("/conversations/{$conv->id}/export")->assertOk();

        // Thông báo môn học
        $this->actingAs($this->lecturer)->post('/announcements', [
            'course_id' => $this->course->id, 'title' => 'Nhắc ôn tập', 'content' => 'Chuẩn bị kiểm tra giữa kỳ.', 'is_pinned' => 1,
        ])->assertSessionHasNoErrors();
        $this->actingAs($this->student)->get('/announcements')->assertOk()->assertSee('Nhắc ôn tập');

        // Xuất CSV thống kê
        foreach (['reviews', 'unanswered', 'students'] as $type) {
            $this->actingAs($this->lecturer)->get("/courses/{$this->course->id}/analytics/export?type={$type}")->assertOk();
        }
    }

    public function test_failed_ai_call_refunds_daily_usage(): void
    {
        $conv = Conversation::create(['user_id' => $this->student->id, 'course_id' => $this->course->id, 'title' => 'x']);
        $sse = "event: error\ndata: ".json_encode(['message' => 'Lỗi giả lập'])."\n\n";
        $this->mock(AiServiceClient::class, fn (MockInterface $m) => $m->shouldReceive('chatStream')->once()->andReturn(Utils::streamFor($sse)));

        $response = $this->actingAs($this->student)->post("/conversations/{$conv->id}/messages", ['content' => 'Test']);
        ob_start(fn () => '');
        $response->baseResponse->sendContent();
        ob_end_flush();

        $this->assertSame(0, DailyUsage::today($this->student));
    }

    public function test_changing_user_role_detaches_old_course_assignments(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $this->actingAs($admin)->put("/admin/users/{$this->lecturer->id}", ['role' => 'student'])->assertSessionHasNoErrors();
        $this->assertSame(0, $this->lecturer->fresh()->courses()->count());
    }
}
