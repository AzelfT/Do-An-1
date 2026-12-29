<?php

namespace Tests\Feature;

use App\Models\Course;
use App\Models\CourseAnnouncement;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class InstallCommandTest extends TestCase
{
    use RefreshDatabase;

    protected function tearDown(): void
    {
        unset($_SERVER['ADMIN_EMAIL'], $_SERVER['ADMIN_PASSWORD'], $_SERVER['DEMO_PASSWORD']);
        parent::tearDown();
    }

    public function test_install_needs_a_strong_admin_password(): void
    {
        $_SERVER['ADMIN_EMAIL'] = 'qtv@example.com';
        $_SERVER['ADMIN_PASSWORD'] = 'ngan';
        $this->artisan('app:install')->assertExitCode(1);
        $this->assertSame(0, User::count());
    }

    public function test_install_creates_only_the_admin_without_demo_password(): void
    {
        $_SERVER['ADMIN_EMAIL'] = 'QTV@example.com';
        $_SERVER['ADMIN_PASSWORD'] = 'mat-khau-dai';
        $this->artisan('app:install')->assertExitCode(0);
        $this->assertSame(['qtv@example.com'], User::pluck('email')->all());
        $this->assertTrue(User::first()->hasVerifiedEmail());
        $this->assertSame(0, Course::count());
    }

    public function test_demo_password_adds_three_lecturers_and_seven_students_to_classes(): void
    {
        $this->app['env'] = 'production';
        User::factory()->create(['role' => 'admin']);
        $_SERVER['DEMO_PASSWORD'] = 'mau-rieng-2026';
        $this->artisan('app:install')->assertExitCode(0);
        $this->artisan('app:install')->assertExitCode(0); // chạy lại không tạo trùng

        $this->assertSame(1, User::where('role', 'admin')->count());
        $this->assertSame(3, User::where('role', 'lecturer')->count());
        $this->assertSame(7, User::where('role', 'student')->whereNotNull('student_code')->count());
        foreach (User::where('role', '!=', 'admin')->withCount('courses')->get() as $user) {
            $this->assertTrue(Hash::check('mau-rieng-2026', $user->password), $user->email);
            $this->assertTrue($user->hasVerifiedEmail(), $user->email);
            $this->assertGreaterThan(0, $user->courses_count, "{$user->email} chưa có lớp");
        }
        // Trên máy chủ thật mã lớp không được đoán ra, và không có thông báo mẫu
        $this->assertSame(0, Course::whereIn('join_code', ['CTDL2026', 'CSDL2026', 'MMT2026'])->count());
        $this->assertSame(3, Course::whereNotNull('join_code')->count());
        $this->assertSame(0, CourseAnnouncement::count());
    }

    public function test_local_seed_keeps_the_documented_accounts_and_class_codes(): void
    {
        $this->seed();
        $this->assertSame(8, User::where('role', 'student')->count());
        $this->assertSame(4, User::where('role', 'lecturer')->count());
        $this->assertTrue(Hash::check('password', User::where('email', 'sv22004008@tlht.test')->first()->password));
        $this->assertSame(3, Course::whereIn('join_code', ['CTDL2026', 'CSDL2026', 'MMT2026'])->count());
        $this->assertSame(2, CourseAnnouncement::count());
    }
}
