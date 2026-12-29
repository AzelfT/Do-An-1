<?php

namespace Tests\Feature\Auth;

use App\Models\Course;
use App\Models\User;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class RegistrationTest extends TestCase
{
    use RefreshDatabase;

    private function form(array $override = []): array
    {
        return $override + [
            'join_code' => 'CTDL2026', 'student_code' => '22009999', 'name' => 'Nguyễn Văn B', 'email' => 'b@vlute.edu.vn',
            'password' => 'matkhau123', 'password_confirmation' => 'matkhau123',
        ];
    }

    private function course(): Course
    {
        return Course::create(['code' => 'CTDL', 'name' => 'Cấu trúc dữ liệu', 'join_code' => 'CTDL2026']);
    }

    public function test_registration_screen_can_be_rendered(): void
    {
        $this->get('/register?ma=ctdl-2026')->assertOk()->assertSee('Đăng ký tài khoản')->assertSee('CTDL2026');
        $this->get('/login')->assertSee('Đăng ký tài khoản mới');
    }

    public function test_student_registers_with_a_class_code_and_is_in_the_class_right_away(): void
    {
        config(['mail.default' => 'smtp']);
        Notification::fake();
        $course = $this->course();

        // Mã gõ chữ thường, có khoảng trắng vẫn nhận; email và MSSV được chuẩn hóa
        $this->post('/register', $this->form(['join_code' => ' ctdl 2026 ', 'email' => 'B@VLUTE.edu.vn', 'student_code' => 'sv01']))
            ->assertRedirect(route('dashboard', absolute: false));

        $this->assertAuthenticated();
        $user = User::where('email', 'b@vlute.edu.vn')->firstOrFail();
        $this->assertSame(['student', 'SV01'], [$user->role, $user->student_code]);
        $this->assertTrue($course->students()->whereKey($user->id)->exists());
        $this->assertNull($user->email_verified_at);
        Notification::assertSentTo($user, VerifyEmail::class);
    }

    public function test_no_account_is_created_without_a_valid_class_code_and_student_code(): void
    {
        $course = $this->course();
        $this->post('/register', $this->form(['join_code' => '']))->assertSessionHasErrors('join_code');
        $this->post('/register', $this->form(['join_code' => 'SAIMA1']))->assertSessionHasErrors('join_code');
        $this->post('/register', $this->form(['student_code' => '']))->assertSessionHasErrors('student_code');
        $course->update(['join_code' => null]); // lớp đã đóng
        $this->post('/register', $this->form())->assertSessionHasErrors('join_code');

        $this->assertSame(0, User::count());
        $this->assertGuest();
    }

    public function test_registration_cannot_choose_another_role(): void
    {
        $this->course();
        $this->post('/register', $this->form(['role' => 'admin']));
        $this->assertSame('student', User::firstOrFail()->role);
    }

    /** Máy chạy MAIL_MAILER=log không gửi thư thật, không được để sinh viên kẹt ở trang xác minh. */
    public function test_account_is_usable_when_the_app_cannot_send_real_mail(): void
    {
        config(['mail.default' => 'log']);
        $this->course();
        $this->post('/register', $this->form());
        $this->get('/dashboard')->assertOk()->assertSee('Cấu trúc dữ liệu');
    }

    public function test_registration_rejects_weak_or_mismatched_password(): void
    {
        $this->course();
        $this->post('/register', $this->form(['password' => 'password', 'password_confirmation' => 'password']))->assertSessionHasErrors('password');
        $this->post('/register', $this->form(['password_confirmation' => 'khac12345']))->assertSessionHasErrors('password');
        $this->assertGuest();
    }

    public function test_unverified_user_is_sent_to_verification_page(): void
    {
        $user = User::factory()->unverified()->create(['role' => 'student']);

        $this->actingAs($user)->get('/hoi-dap')->assertRedirect(route('verification.notice'));
        $this->actingAs($user)->get('/verify-email')->assertOk()->assertSee('Xác minh email');
    }
}
