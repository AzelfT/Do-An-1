<?php

namespace Tests\Feature;

use App\Models\Conversation;
use App\Models\Course;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Mọi trang chính phải hiển thị được (bắt lỗi cú pháp Blade, biến thiếu...). */
class PagesRenderTest extends TestCase
{
    use RefreshDatabase;

    /** InfinityFree trả 403 cho mọi địa chỉ có chữ "chat" hoặc "includes", kể cả tệp JS. */
    public function test_no_public_address_uses_a_word_blocked_by_the_hosting(): void
    {
        $paths = collect(app('router')->getRoutes()->getRoutes())->map->uri()
            ->merge(array_column(json_decode(file_get_contents(public_path('build/manifest.json')), true), 'file'));
        $this->assertSame([], $paths->filter(fn ($p) => preg_match('/chat|includes/i', $p))->values()->all());
    }

    public function test_main_pages_render_for_each_role(): void
    {
        $course = Course::create(['code' => 'CTDL', 'name' => 'Cấu trúc dữ liệu']);
        $admin = User::factory()->create(['role' => 'admin']);
        $lecturer = User::factory()->create(['role' => 'lecturer']);
        $student = User::factory()->create(['role' => 'student']);
        $course->users()->attach($lecturer->id, ['role_in_course' => 'lecturer']);
        $course->users()->attach($student->id, ['role_in_course' => 'student']);
        $conversation = Conversation::create(['user_id' => $student->id, 'course_id' => $course->id, 'title' => 'Hỏi thử']);
        $conversation->messages()->create(['role' => 'user', 'content' => 'Quick Sort là gì?']);
        $conversation->messages()->create(['role' => 'assistant', 'content' => 'Là thuật toán chia để trị [1].']);

        $this->get('/login')->assertOk()->assertSee('Trợ lý học tập ảo');
        $this->actingAs($student)->get('/hoi-dap')->assertOk()->assertSee('Xin chào');
        $this->actingAs($student)->get("/hoi-dap/{$conversation->id}")->assertOk()->assertSee('Hỏi thử');
        $this->actingAs($lecturer)->get("/documents/{$course->id}")->assertOk();
        $this->actingAs($lecturer)->get("/courses/{$course->id}/analytics")->assertOk();
        $this->actingAs($lecturer)->get('/analytics')->assertOk()->assertSee('CTDL');
        $this->actingAs($admin)->get('/analytics')->assertOk()->assertSee('CTDL');
        $this->actingAs($admin)->get('/admin/courses')->assertOk()->assertSee($course->join_code);
        $this->actingAs($admin)->get('/admin/users')->assertOk();
        $this->actingAs($admin)->get('/admin/settings')->assertOk();
        $this->actingAs($student)->get('/profile')->assertOk();
        $this->actingAs($student)->get("/materials/{$course->id}")->assertOk();
        $this->actingAs($student)->get('/quizzes')->assertOk();
        $this->actingAs($student)->get('/bookmarks')->assertOk();
        $this->actingAs($student)->get('/announcements')->assertOk();
        $this->actingAs($student)->get('/dashboard')->assertOk()->assertSee('Hỏi thử');
        $this->actingAs($lecturer)->get('/dashboard')->assertOk()->assertSee($course->join_code);
        $this->actingAs($admin)->get('/dashboard')->assertOk()->assertSee('CTDL');
        $this->actingAs($lecturer)->get("/members/{$course->id}")->assertOk()->assertSee($course->join_code);
        $this->actingAs($lecturer)->get('/announcements')->assertOk();
    }
}
