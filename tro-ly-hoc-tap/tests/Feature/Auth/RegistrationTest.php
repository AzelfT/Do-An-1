<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class RegistrationTest extends TestCase
{
    use RefreshDatabase;

    public function test_registration_screen_can_be_rendered(): void
    {
        $this->get('/register')->assertStatus(200)->assertSee('Đăng ký tài khoản');
        $this->get('/login')->assertSee('Đăng ký tài khoản mới');
    }

    public function test_new_users_can_register_as_student_and_receive_verification_email(): void
    {
        Notification::fake();

        $response = $this->post('/register', [
            'name' => 'Test User',
            'email' => 'Test@Gmail.com',
            'password' => 'matkhau123',
            'password_confirmation' => 'matkhau123',
        ]);

        $this->assertAuthenticated();
        $response->assertRedirect(route('dashboard', absolute: false));
        $user = User::where('email', 'test@gmail.com')->first();
        $this->assertNotNull($user, 'email phải được lưu dạng chữ thường');
        $this->assertSame('student', $user->role);
        $this->assertNull($user->email_verified_at);
        Notification::assertSentTo($user, VerifyEmail::class);
    }

    public function test_registration_rejects_weak_or_mismatched_password(): void
    {
        $this->post('/register', ['name' => 'A B', 'email' => 'a@gmail.com', 'password' => 'password', 'password_confirmation' => 'password'])
            ->assertSessionHasErrors('password');
        $this->post('/register', ['name' => 'A B', 'email' => 'a@gmail.com', 'password' => 'matkhau123', 'password_confirmation' => 'khac12345'])
            ->assertSessionHasErrors('password');
        $this->assertGuest();
    }

    public function test_unverified_user_is_sent_to_verification_page(): void
    {
        $user = User::factory()->unverified()->create(['role' => 'student']);

        $this->actingAs($user)->get('/chat')->assertRedirect(route('verification.notice'));
        $this->actingAs($user)->get('/verify-email')->assertOk()->assertSee('Xác minh email');
    }
}
