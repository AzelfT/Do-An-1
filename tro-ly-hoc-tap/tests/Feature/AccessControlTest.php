<?php

namespace Tests\Feature;

use App\Models\Conversation;
use App\Models\Course;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Kiểm thử phân quyền theo vai trò và theo môn học (NFR06). */
class AccessControlTest extends TestCase
{
    use RefreshDatabase;

    private function course(): Course
    {
        return Course::create(['code' => 'CTDL', 'name' => 'Cấu trúc dữ liệu']);
    }

    public function test_student_cannot_open_document_or_admin_pages(): void
    {
        $student = User::factory()->create(['role' => 'student']);

        $this->actingAs($student)->get('/documents')->assertForbidden();
        $this->actingAs($student)->get('/admin/courses')->assertForbidden();
    }

    public function test_lecturer_only_manages_assigned_course(): void
    {
        $lecturer = User::factory()->create(['role' => 'lecturer']);
        $mine = $this->course();
        $other = Course::create(['code' => 'CSDL', 'name' => 'Cơ sở dữ liệu']);
        $mine->users()->attach($lecturer->id, ['role_in_course' => 'lecturer']);

        $this->actingAs($lecturer)->get("/documents/{$mine->id}")->assertOk();
        $this->actingAs($lecturer)->get("/documents/{$other->id}")->assertForbidden();
    }

    public function test_student_cannot_start_conversation_in_unassigned_course(): void
    {
        $student = User::factory()->create(['role' => 'student']);
        $course = $this->course();

        $this->actingAs($student)->post('/conversations', ['course_id' => $course->id])->assertForbidden();
    }

    public function test_student_cannot_read_someone_elses_conversation(): void
    {
        $course = $this->course();
        $owner = User::factory()->create(['role' => 'student']);
        $intruder = User::factory()->create(['role' => 'student']);
        $conversation = Conversation::create(['user_id' => $owner->id, 'course_id' => $course->id, 'title' => 'x']);

        $this->actingAs($intruder)->get("/hoi-dap/{$conversation->id}")->assertForbidden();
        $this->actingAs($intruder)->postJson("/conversations/{$conversation->id}/messages", ['content' => 'hi'])->assertForbidden();
    }

    public function test_daily_question_limit_is_enforced(): void
    {
        \App\Models\Setting::create(['key' => 'rag.daily_limit', 'value' => '2']);
        $course = $this->course();
        $student = User::factory()->create(['role' => 'student']);
        $course->enroll($student);
        $course->documents()->create(['original_name' => 'a.txt', 'file_path' => 'a', 'file_type' => 'txt', 'file_hash' => str_repeat('a', 64), 'status' => 'ready']);
        $conversation = Conversation::create(['user_id' => $student->id, 'course_id' => $course->id, 'title' => 'x']);
        \App\Models\DailyUsage::record($student);
        \App\Models\DailyUsage::record($student);

        $this->actingAs($student)->postJson("/conversations/{$conversation->id}/messages", ['content' => 'câu 3'])
            ->assertStatus(429);

        // Xóa hội thoại rồi hỏi ở hội thoại mới vẫn bị chặn
        $conversation->delete();
        $new = Conversation::create(['user_id' => $student->id, 'course_id' => $course->id, 'title' => 'y']);
        $this->actingAs($student)->postJson("/conversations/{$new->id}/messages", ['content' => 'câu 3'])
            ->assertStatus(429);
    }

    public function test_assign_member_requires_user_and_matching_role(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $student = User::factory()->create(['role' => 'student']);
        $course = $this->course();

        // để trống tất cả
        $this->actingAs($admin)->post("/admin/courses/{$course->id}/members", [])
            ->assertSessionHasErrors(['user_id', 'role_in_course']);
        // sinh viên nhưng chọn vai trò giảng viên
        $this->actingAs($admin)->post("/admin/courses/{$course->id}/members", ['user_id' => $student->id, 'role_in_course' => 'lecturer'])
            ->assertSessionHasErrors('role_in_course');
        // hợp lệ, rồi gán trùng
        $this->actingAs($admin)->post("/admin/courses/{$course->id}/members", ['user_id' => $student->id, 'role_in_course' => 'student'])
            ->assertSessionHasNoErrors();
        $this->actingAs($admin)->post("/admin/courses/{$course->id}/members", ['user_id' => $student->id, 'role_in_course' => 'student'])
            ->assertSessionHasErrors('user_id');
        $this->assertSame(1, $course->users()->count());
    }

    public function test_course_requires_valid_code_and_name(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);

        $this->actingAs($admin)->post('/admin/courses', ['code' => '', 'name' => ''])->assertSessionHasErrors(['code', 'name']);
        $this->actingAs($admin)->post('/admin/courses', ['code' => 'CT DL', 'name' => 'Cấu trúc'])->assertSessionHasErrors('code');
        $this->actingAs($admin)->post('/admin/courses', ['code' => 'qtm', 'name' => 'Quản trị mạng'])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('courses', ['code' => 'QTM']);
    }

    public function test_dashboard_differs_by_role(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'admin']))->get('/dashboard')->assertOk()->assertSee('Cần xử lý');
        $this->actingAs(User::factory()->create(['role' => 'lecturer']))->get('/dashboard')->assertOk()->assertSee('chưa được phân công');
        $this->actingAs(User::factory()->create(['role' => 'student']))->get('/dashboard')->assertOk()->assertSee('chưa ở trong lớp nào');
    }
}
