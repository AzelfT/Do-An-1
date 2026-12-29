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
     * Dữ liệu mẫu để chạy thử trên Laragon.
     * Tài khoản test (mật khẩu chung: password):
     *   admin@tlht.test (quản trị) · giangvien@tlht.test (giảng viên) · sinhvien@tlht.test (sinh viên)
     */
    public function run(): void
    {
        $admin = User::create(['name' => 'Quản trị viên', 'email' => 'admin@tlht.test', 'password' => 'password', 'role' => 'admin']);
        $lecturer = User::create(['name' => 'Giảng viên mẫu', 'email' => 'giangvien@tlht.test', 'password' => 'password', 'role' => 'lecturer']);
        $student = User::create(['name' => 'Sinh viên mẫu', 'email' => 'sinhvien@tlht.test', 'password' => 'password', 'role' => 'student']);

        $ctdl = Course::create([
            'code' => 'CTDL',
            'name' => 'Cấu trúc dữ liệu và giải thuật',
            'description' => 'Môn học thử nghiệm cho trợ lý học tập ảo.',
        ]);
        $ctdl->users()->attach($lecturer->id, ['role_in_course' => 'lecturer']);
        $ctdl->users()->attach($student->id, ['role_in_course' => 'student']);

        foreach ([$admin, $lecturer, $student] as $u) {
            $u->markEmailAsVerified(); // tài khoản mẫu không cần xác minh email
        }

        foreach (Setting::DEFAULTS as $key => $value) {
            Setting::create(['key' => $key, 'value' => $value]);
        }
    }
}
