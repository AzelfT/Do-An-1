<?php

namespace Tests\Feature;

use App\Models\Conversation;
use App\Models\Course;
use App\Models\Feedback;
use App\Models\Message;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Đánh giá 1–5 sao và thống kê số lượng từng mức sao cho giảng viên, quản trị viên. */
class RatingTest extends TestCase
{
    use RefreshDatabase;

    private function answer(User $student, Course $course, string $question = 'Quick Sort là gì?'): Message
    {
        $conversation = Conversation::create(['user_id' => $student->id, 'course_id' => $course->id, 'title' => 'x']);

        return $conversation->messages()->create(['role' => 'assistant', 'content' => 'Trả lời [1].', 'rewritten_query' => $question]);
    }

    public function test_student_rates_from_one_to_five_and_can_change_it(): void
    {
        $student = User::factory()->create(['role' => 'student']);
        $message = $this->answer($student, Course::create(['code' => 'CTDL', 'name' => 'Cấu trúc dữ liệu']));

        foreach ([0, 6, -1, 'abc', 2.5] as $bad) {
            $this->actingAs($student)->postJson("/messages/{$message->id}/feedback", ['rating' => $bad])->assertStatus(422);
        }
        $this->actingAs($student)->postJson("/messages/{$message->id}/feedback", ['rating' => 2, 'comment' => 'Thiếu ví dụ'])->assertOk();
        // đổi số sao không làm mất góp ý, không tạo bản ghi thứ hai
        $this->actingAs($student)->postJson("/messages/{$message->id}/feedback", ['rating' => 4])->assertOk();

        $this->assertSame(1, Feedback::count());
        $this->assertSame(4, Feedback::first()->rating);
        $this->assertSame('Thiếu ví dụ', Feedback::first()->comment);
    }

    public function test_only_the_owner_can_rate(): void
    {
        $owner = User::factory()->create(['role' => 'student']);
        $message = $this->answer($owner, Course::create(['code' => 'CTDL', 'name' => 'Cấu trúc dữ liệu']));

        $this->actingAs(User::factory()->create(['role' => 'student']))
            ->postJson("/messages/{$message->id}/feedback", ['rating' => 5])->assertForbidden();
    }

    public function test_lecturer_and_admin_see_the_count_of_each_star(): void
    {
        $lecturer = User::factory()->create(['role' => 'lecturer']);
        $student = User::factory()->create(['role' => 'student']);
        $mine = Course::create(['code' => 'CTDL', 'name' => 'Cấu trúc dữ liệu']);
        $other = Course::create(['code' => 'CSDL', 'name' => 'Cơ sở dữ liệu']);
        $mine->users()->attach($lecturer->id, ['role_in_course' => 'lecturer']);
        foreach ([[5, $mine], [5, $mine], [4, $mine], [1, $mine], [3, $other]] as [$stars, $course]) {
            $m = $this->answer($student, $course, "Câu {$stars} sao {$course->code}");
            Feedback::create(['message_id' => $m->id, 'user_id' => $student->id, 'rating' => $stars]);
        }

        $this->actingAs($lecturer)->get("/courses/{$mine->id}/analytics")->assertOk()
            ->assertViewHas('ratings', fn ($r) => $r['stars']->all() === [5 => 2, 4 => 1, 3 => 0, 2 => 0, 1 => 1]
                && $r['total'] === 4 && $r['average'] === 3.8);
        // lọc theo mức sao
        $this->actingAs($lecturer)->get("/courses/{$mine->id}/analytics?sao=1")->assertOk()
            ->assertSee('Câu 1 sao CTDL')->assertDontSee('Câu 4 sao CTDL');

        // giảng viên không thấy môn khác, quản trị viên thấy tất cả, sinh viên bị chặn
        $this->actingAs($lecturer)->get('/analytics')->assertOk()->assertSee('CTDL')->assertDontSee('CSDL')
            ->assertViewHas('overall', fn ($o) => $o['total'] === 4);
        $this->actingAs($lecturer)->get("/courses/{$other->id}/analytics")->assertForbidden();
        $this->actingAs(User::factory()->create(['role' => 'admin']))->get('/analytics')->assertOk()->assertSee('CSDL')
            ->assertViewHas('overall', fn ($o) => $o['total'] === 5 && $o['stars'][3] === 1);
        $this->actingAs($student)->get('/analytics')->assertForbidden();
    }
}
