<?php

namespace Tests\Feature;

use App\Jobs\IndexDocumentJob;
use App\Models\Chunk;
use App\Models\Conversation;
use App\Models\Course;
use App\Models\DailyUsage;
use App\Models\Document;
use App\Models\Feedback;
use App\Models\QuizAttempt;
use App\Models\User;
use App\Services\AiServiceClient;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Queue;
use Mockery\MockInterface;
use Tests\TestCase;

/** Luật về lớp học và tài khoản: ai được tạo tài khoản, ai được vào lớp, rời lớp thì còn làm được gì. */
class ClassAndAccountRulesTest extends TestCase
{
    use RefreshDatabase;

    private Course $course;

    private User $admin;

    private User $lecturer;

    private User $student;

    protected function setUp(): void
    {
        parent::setUp();
        $this->course = Course::create(['code' => 'CTDL', 'name' => 'Cấu trúc dữ liệu', 'join_code' => 'CTDL2026']);
        $this->admin = User::factory()->create(['role' => 'admin']);
        $this->lecturer = User::factory()->create(['role' => 'lecturer']);
        $this->student = User::factory()->create(['role' => 'student', 'student_code' => '22004001']);
        $this->course->users()->attach($this->lecturer->id, ['role_in_course' => 'lecturer']);
        $this->course->enroll($this->student);
    }

    private function document(array $data = []): Document
    {
        return $this->course->documents()->create($data + ['original_name' => 'chuong3.txt', 'file_path' => 'documents/1/x.txt',
            'file_type' => 'txt', 'file_hash' => fake()->sha256(), 'status' => 'ready', 'num_chunks' => 1]);
    }

    // ---------- Vào lớp bằng mã tham gia ----------

    public function test_existing_student_joins_another_class_with_its_code(): void
    {
        $other = Course::create(['code' => 'CSDL', 'name' => 'Cơ sở dữ liệu']);
        $this->assertMatchesRegularExpression('/^[A-HJKMNP-Z2-9]{6}$/', $other->join_code);

        $this->actingAs($this->student)->post('/join', ['join_code' => strtolower($other->join_code)])->assertSessionHasNoErrors();
        $this->assertTrue($other->students()->whereKey($this->student->id)->exists());
        $this->post('/join', ['join_code' => $other->join_code])->assertSessionHasErrors('join_code'); // đã ở trong lớp
        $this->post('/join', ['join_code' => 'KHONGCO'])->assertSessionHasErrors('join_code');

        // Giảng viên không tự vào lớp như sinh viên
        $this->actingAs($this->lecturer)->post('/join', ['join_code' => $other->join_code])->assertForbidden();
    }

    public function test_only_the_class_lecturer_renews_or_closes_the_code(): void
    {
        $outsider = User::factory()->create(['role' => 'lecturer']);
        $this->actingAs($outsider)->post("/courses/{$this->course->id}/join-code")->assertForbidden();
        $this->actingAs($this->student)->delete("/courses/{$this->course->id}/join-code")->assertForbidden();

        $this->actingAs($this->lecturer)->post("/courses/{$this->course->id}/join-code")->assertSessionHasNoErrors();
        $this->assertNotSame('CTDL2026', $this->course->fresh()->join_code);
        $this->delete("/courses/{$this->course->id}/join-code");
        $this->assertNull($this->course->fresh()->join_code);

        // Lớp đóng không nhận mã rỗng, sinh viên đang học vẫn ở trong lớp
        $newcomer = User::factory()->create();
        $this->actingAs($newcomer)->post('/join', ['join_code' => ' - '])->assertSessionHasErrors('join_code');
        $this->assertSame(1, $this->course->students()->count());
    }

    // ---------- Giảng viên không tạo tài khoản ----------

    public function test_lecturer_adds_existing_students_but_never_creates_accounts(): void
    {
        $a = User::factory()->create(['student_code' => '22004002']);
        $b = User::factory()->create(['email' => 'b@vlute.edu.vn']);
        $count = User::count();

        // Dán cả bảng Excel: dòng tiêu đề, MSSV, email, người chưa có tài khoản, giảng viên
        $list = "MSSV\tHọ tên\n22004002\tTrần A\nB@vlute.edu.vn\n22009999;Người Mới;moi@vlute.edu.vn\n{$this->lecturer->email}\n22004001";
        $this->actingAs($this->lecturer)->post("/courses/{$this->course->id}/students", ['identifiers' => $list])
            ->assertSessionHas('status', 'Đã thêm 2 sinh viên vào lớp CTDL, 1 người đã ở trong lớp từ trước.')
            ->assertSessionHasErrors('identifiers');
        $this->assertStringContainsString('22009999', session('errors')->first('identifiers'));

        $this->assertEqualsCanonicalizing([$a->id, $b->id, $this->student->id], $this->course->students()->pluck('users.id')->all());
        $this->assertSame($count, User::count());

        // Không còn đường dẫn tạo tài khoản cho giảng viên
        $this->post("/courses/{$this->course->id}/students/create", ['name' => 'x'])->assertStatus(405);
        $this->post('/admin/users', ['role' => 'student'])->assertForbidden();
        $this->post('/admin/users/import')->assertForbidden();
    }

    public function test_lecturer_manages_only_own_class_and_only_students(): void
    {
        $other = Course::create(['code' => 'CSDL', 'name' => 'Cơ sở dữ liệu']);
        $colleague = User::factory()->create(['role' => 'lecturer']);
        $this->course->users()->attach($colleague->id, ['role_in_course' => 'lecturer']);

        $this->actingAs($this->lecturer)->get("/members/{$other->id}")->assertForbidden();
        $this->post("/courses/{$other->id}/students", ['identifiers' => '22004001'])->assertForbidden();
        $this->delete("/courses/{$this->course->id}/students/{$colleague->id}")->assertNotFound();
        $this->delete("/courses/{$this->course->id}/students/{$this->student->id}")->assertSessionHasNoErrors();
        $this->assertSame(0, $this->course->students()->count());
    }

    // ---------- Quản trị viên cấp tài khoản ----------

    public function test_admin_creates_a_student_with_class_and_temporary_password(): void
    {
        $data = ['role' => 'student', 'name' => 'Lê Thị C', 'email' => 'C@vlute.edu.vn'];
        $this->actingAs($this->admin)->post('/admin/users', $data)->assertSessionHasErrors(['student_code', 'course_id']);

        $this->post('/admin/users', $data + ['student_code' => 'sv-03', 'course_id' => $this->course->id])->assertSessionHasNoErrors();
        $user = User::where('email', 'c@vlute.edu.vn')->firstOrFail();
        $password = session('credentials')[0]['password'];
        $this->assertTrue(Hash::check($password, $user->password));
        $this->assertTrue($this->course->students()->whereKey($user->id)->exists());
        $this->get('/admin/users')->assertOk()->assertSee('Mật khẩu tạm');

        // Lần đăng nhập đầu buộc đổi mật khẩu
        auth()->logout();
        $this->post('/login', ['email' => 'c@vlute.edu.vn', 'password' => $password]);
        $this->get('/hoi-dap')->assertRedirect(route('password.first'));
        $this->get('/first-password')->assertOk();
        $this->put('/first-password', ['password' => $password, 'password_confirmation' => $password])->assertSessionHasErrors('password');
        $this->put('/first-password', ['password' => 'matkhau456', 'password_confirmation' => 'matkhau456'])->assertRedirect(route('dashboard'));
        $this->get('/hoi-dap')->assertOk();
        $this->get('/first-password')->assertRedirect(route('dashboard'));
    }

    public function test_admin_imports_a_class_list_from_vietnamese_excel_csv(): void
    {
        User::factory()->create(['student_code' => '22005555', 'email' => 'khac@vlute.edu.vn']);
        $csv = "\xEF\xBB\xBFMSSV;Họ tên;Email\r\n22004010;Nguyễn Văn A;a@vlute.edu.vn\r\n22004001;Đã Có;{$this->student->email}\r\n22005555;Trùng;trung@vlute.edu.vn\r\nthiếu cột\r\n";
        $before = $this->student->password;

        $this->actingAs($this->admin)->post('/admin/users/import', ['course_id' => $this->course->id, 'csv' => UploadedFile::fake()->createWithContent('lop.csv', $csv)])
            ->assertSessionHasErrors('csv');
        $this->assertSame(['22004010'], array_column(session('credentials'), 'code'));
        $this->assertCount(2, session('errors')->get('csv'));
        $this->assertSame(2, $this->course->students()->count());
        $this->assertSame($before, $this->student->fresh()->password);
        $this->assertDatabaseMissing('users', ['email' => 'trung@vlute.edu.vn']);
    }

    public function test_admin_edits_and_resets_accounts(): void
    {
        $this->actingAs($this->admin)->put("/admin/users/{$this->student->id}", ['name' => 'Tên Mới', 'email' => 'moi@vlute.edu.vn', 'role' => 'student', 'student_code' => '22007777'])
            ->assertSessionHasNoErrors();
        $this->assertSame(['Tên Mới', '22007777'], [$this->student->fresh()->name, $this->student->fresh()->student_code]);
        $this->assertSame(1, $this->course->students()->count()); // không đổi vai trò thì giữ nguyên lớp

        $this->post("/admin/users/{$this->student->id}/reset-password")->assertSessionHas('credentials');
        $this->assertTrue($this->student->fresh()->must_change_password);
        $this->post("/admin/users/{$this->admin->id}/reset-password")->assertStatus(422);
        $this->get('/admin/users?chua_co_lop=1')->assertOk()->assertDontSee('moi@vlute.edu.vn');
    }

    public function test_student_code_is_set_once_and_staff_cannot_delete_themselves(): void
    {
        $this->actingAs($this->student)->patch('/profile', ['name' => 'A B', 'email' => $this->student->email, 'student_code' => '99999999'])->assertSessionHasNoErrors();
        $this->assertSame('22004001', $this->student->fresh()->student_code);

        $noCode = User::factory()->create();
        $this->actingAs($noCode)->patch('/profile', ['name' => 'A B', 'email' => $noCode->email, 'student_code' => 'sv09'])->assertSessionHasNoErrors();
        $this->assertSame('SV09', $noCode->fresh()->student_code);

        $this->actingAs($this->admin)->delete('/profile', ['password' => 'password'])->assertForbidden();
        $this->actingAs($this->lecturer)->get('/profile')->assertOk()->assertDontSee('Xóa tài khoản');
    }

    // ---------- Hỏi đáp ----------

    public function test_student_removed_from_class_can_read_but_not_ask(): void
    {
        $doc = $this->document();
        $chunk = Chunk::create(['document_id' => $doc->id, 'course_id' => $this->course->id, 'chunk_index' => 0, 'content' => 'x']);
        $conversation = Conversation::create(['user_id' => $this->student->id, 'course_id' => $this->course->id, 'title' => 'Cũ']);
        $question = $conversation->messages()->create(['role' => 'user', 'content' => 'Câu cũ?']);
        $answer = $conversation->messages()->create(['parent_id' => $question->id, 'role' => 'assistant', 'content' => 'A [1]', 'rewritten_query' => 'Q']);
        $answer->sources()->create(['chunk_id' => $chunk->id, 'rank' => 1, 'quote' => 'x']);
        $quiz = QuizAttempt::create(['user_id' => $this->student->id, 'course_id' => $this->course->id, 'title' => 't', 'difficulty' => 'easy', 'total_questions' => 1, 'questions_json' => []]);
        $this->course->users()->detach($this->student->id);

        $this->actingAs($this->student)->get("/hoi-dap/{$conversation->id}")->assertOk()->assertSee('Câu cũ?')->assertSee('không còn trong lớp')->assertDontSee('id="ask-form"', false);
        $this->postJson("/conversations/{$conversation->id}/messages", ['content' => 'Câu mới'])->assertForbidden();
        $this->postJson("/messages/{$answer->id}/suggestions")->assertForbidden();
        $this->getJson("/chunks/{$chunk->id}")->assertForbidden();
        $this->post("/quizzes/{$quiz->id}/submit", ['answers' => []])->assertForbidden();
        $this->assertSame(0, DailyUsage::today($this->student));
    }

    public function test_asking_a_class_without_documents_costs_nothing(): void
    {
        $conversation = Conversation::create(['user_id' => $this->student->id, 'course_id' => $this->course->id, 'title' => 'x']);
        $this->actingAs($this->student)->postJson("/conversations/{$conversation->id}/messages", ['content' => 'Hỏi'])->assertStatus(422);
        $this->assertSame(0, DailyUsage::today($this->student));
        $this->get("/hoi-dap/{$conversation->id}")->assertOk()->assertSee('chưa có tài liệu nào');
    }

    public function test_new_conversation_reuses_the_empty_one(): void
    {
        $this->actingAs($this->student)->post('/conversations', ['course_id' => $this->course->id]);
        $this->post('/conversations', ['course_id' => $this->course->id]);
        $this->assertSame(1, Conversation::count());
        Conversation::first()->messages()->create(['role' => 'user', 'content' => 'x']);
        $this->post('/conversations', ['course_id' => $this->course->id]);
        $this->assertSame(2, Conversation::count());
    }

    public function test_hidden_document_text_is_not_served_to_students(): void
    {
        $chunk = Chunk::create(['document_id' => $this->document(['is_active' => false])->id, 'course_id' => $this->course->id, 'chunk_index' => 0, 'content' => 'Nội dung ẩn']);
        $this->actingAs($this->student)->getJson("/chunks/{$chunk->id}")->assertNotFound();
        $this->actingAs($this->lecturer)->getJson("/chunks/{$chunk->id}")->assertOk();
    }

    // ---------- Tài liệu và thống kê ----------

    public function test_reindex_waits_for_the_running_job_and_recovers_from_a_dead_one(): void
    {
        Queue::fake();
        $doc = $this->document(['status' => 'processing']);
        $this->actingAs($this->lecturer)->post("/documents/{$doc->id}/reindex")->assertSessionHasErrors('file');
        Queue::assertNothingPushed();

        $this->travel(21)->minutes(); // worker chết giữa chừng
        $this->post("/documents/{$doc->id}/reindex")->assertSessionHasNoErrors();
        Queue::assertPushed(IndexDocumentJob::class, 1);

        (new IndexDocumentJob($doc))->failed(null);
        $this->assertSame('failed', $doc->fresh()->status);
    }

    public function test_deleting_offers_force_when_ai_service_is_off(): void
    {
        $doc = $this->document();
        $this->mock(AiServiceClient::class, function (MockInterface $m) {
            $m->shouldReceive('health', 'deleteDocument')->andThrow(new \RuntimeException('tắt'));
        });
        $this->actingAs($this->admin)->delete("/admin/courses/{$this->course->id}")->assertSessionHasErrors('course');
        $this->get('/admin/courses')->assertSee('Vẫn xóa mà không cần AI Service');
        $this->delete("/documents/{$doc->id}")->assertSessionHas('forceDelete');
        $this->assertDatabaseCount('documents', 1);
        $this->delete("/admin/courses/{$this->course->id}", ['force' => 1])->assertSessionHasNoErrors();
        $this->assertDatabaseCount('courses', 0);
    }

    public function test_materials_open_a_course_that_has_documents_first(): void
    {
        $empty = Course::create(['code' => 'AAA', 'name' => 'Môn trống', 'join_code' => 'AAA2026']);
        $empty->enroll($this->student);
        $this->document();
        $this->assertSame($this->course->id, $this->actingAs($this->student)->get('/materials')->assertOk()['course']->id);
        $this->assertSame($empty->id, $this->get("/materials/{$empty->id}")->assertOk()['course']->id);
    }

    public function test_statistics_count_students_only_and_csv_is_safe_for_excel(): void
    {
        foreach ([[$this->student, 2], [$this->lecturer, 5]] as [$user, $stars]) {
            $c = Conversation::create(['user_id' => $user->id, 'course_id' => $this->course->id, 'title' => 'x']);
            $q = $c->messages()->create(['role' => 'user', 'content' => '=HYPERLINK("http://x")']);
            $a = $c->messages()->create(['parent_id' => $q->id, 'role' => 'assistant', 'content' => 'A', 'answered' => false, 'tokens_used' => 100]);
            Feedback::create(['message_id' => $a->id, 'user_id' => $user->id, 'rating' => $stars]);
        }
        $page = $this->actingAs($this->lecturer)->get("/courses/{$this->course->id}/analytics")->assertOk();
        $this->assertSame([1, 100, 1, 2.0], [$page['totalQuestions'], $page['totalTokens'], $page['unansweredCount'], (float) $page['ratings']['average']]);
        $this->assertCount(1, $page['unanswered']); // danh sách phải khớp với con số, không lẫn câu giảng viên hỏi thử

        $csv = $this->get("/courses/{$this->course->id}/analytics/export?type=unanswered")->streamedContent();
        $this->assertStringContainsString("'=HYPERLINK", $csv);
        $this->assertSame(1, substr_count($csv, 'HYPERLINK'));
    }
}
