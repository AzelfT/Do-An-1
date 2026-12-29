<?php

namespace Database\Seeders;

use App\Models\Course;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    use WithoutModelEvents;

    /**
     * Dữ liệu mẫu để chạy thử trên Laragon hoặc mo-app.bat.
     * Tài khoản mặc định (mật khẩu chung: password):
     *   admin@tlht.test (quản trị) · giangvien@tlht.test (giảng viên) · sinhvien@tlht.test (sinh viên, MSSV: 22004001)
     * Cùng 3 giảng viên và 7 sinh viên bổ sung từ DemoAccountsSeeder.
     */
    public function run(): void
    {
        $admin = User::firstOrCreate(
            ['email' => 'admin@tlht.test'],
            ['name' => 'Quản trị viên', 'password' => 'password', 'role' => 'admin']
        );
        $lecturer = User::firstOrCreate(
            ['email' => 'giangvien@tlht.test'],
            ['name' => 'Giảng viên mẫu', 'password' => 'password', 'role' => 'lecturer']
        );
        $student = User::firstOrCreate(
            ['email' => 'sinhvien@tlht.test'],
            ['name' => 'Sinh viên mẫu', 'student_code' => '22004001', 'password' => 'password', 'role' => 'student']
        );

        $ctdl = Course::firstOrCreate(
            ['code' => 'CTDL'],
            ['join_code' => 'CTDL2026', 'name' => 'Cấu trúc dữ liệu và giải thuật', 'description' => 'Môn học thử nghiệm cho trợ lý học tập ảo.']
        );
        $ctdl->users()->syncWithoutDetaching([$lecturer->id => ['role_in_course' => 'lecturer']]);
        $ctdl->users()->syncWithoutDetaching([$student->id => ['role_in_course' => 'student']]);

        foreach ([$admin, $lecturer, $student] as $u) {
            if (! $u->hasVerifiedEmail()) {
                $u->markEmailAsVerified(); // tài khoản mẫu không cần xác minh email
            }
        }

        foreach (Setting::DEFAULTS as $key => $value) {
            Setting::firstOrCreate(['key' => $key], ['value' => $value]);
        }

        $this->call(DemoAccountsSeeder::class);
    }
}
