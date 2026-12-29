<?php

namespace Database\Seeders;

use App\Models\Course;
use App\Models\CourseAnnouncement;
use App\Models\User;
use Illuminate\Database\Seeder;

/**
 * Bổ sung thêm 3 giảng viên, 7 sinh viên (có MSSV), 3 môn học và thông báo mẫu.
 * An toàn khi chạy lặp nhiều lần (dùng firstOrCreate / syncWithoutDetaching).
 * Chạy riêng: php artisan db:seed --class=DemoAccountsSeeder
 * Trên máy chủ thật (app:install) dùng mật khẩu riêng, mã lớp ngẫu nhiên và không tạo thông báo mẫu.
 */
class DemoAccountsSeeder extends Seeder
{
    public function run(string $password = 'password'): void
    {
        $public = app()->isProduction();

        // Cập nhật MSSV cho tài khoản sinh viên mẫu mặc định nếu chưa có
        $defaultStudent = User::where('email', 'sinhvien@tlht.test')->first();
        if ($defaultStudent && ! $defaultStudent->student_code) {
            $defaultStudent->update(['student_code' => '22004001']);
        }

        // Thêm 3 giảng viên
        $lecturersData = [
            ['name' => 'TS. Nguyễn Minh Tuấn', 'email' => 'gv.csdl@tlht.test'],
            ['name' => 'ThS. Trần Thị Lan Anh', 'email' => 'gv.mmt@tlht.test'],
            ['name' => 'ThS. Lê Hoàng Nam', 'email' => 'gv.oop@tlht.test'],
        ];
        $lecturers = [];
        foreach ($lecturersData as $data) {
            $u = User::firstOrCreate(
                ['email' => $data['email']],
                ['name' => $data['name'], 'password' => $password, 'role' => 'lecturer']
            );
            if (! $u->hasVerifiedEmail()) {
                $u->markEmailAsVerified();
            }
            $lecturers[$data['email']] = $u;
        }

        // Thêm 7 sinh viên kèm mã số sinh viên (MSSV)
        $studentsData = [
            ['student_code' => '22004002', 'name' => 'Nguyễn Văn An', 'email' => 'sv22004002@tlht.test'],
            ['student_code' => '22004003', 'name' => 'Trần Thị Bích Ngọc', 'email' => 'sv22004003@tlht.test'],
            ['student_code' => '22004004', 'name' => 'Lê Minh Khôi', 'email' => 'sv22004004@tlht.test'],
            ['student_code' => '22004005', 'name' => 'Phạm Thùy Dương', 'email' => 'sv22004005@tlht.test'],
            ['student_code' => '22004006', 'name' => 'Võ Quốc Huy', 'email' => 'sv22004006@tlht.test'],
            ['student_code' => '22004007', 'name' => 'Đặng Ngọc Hân', 'email' => 'sv22004007@tlht.test'],
            ['student_code' => '22004008', 'name' => 'Huỳnh Tấn Phát', 'email' => 'sv22004008@tlht.test'],
        ];
        $students = [];
        foreach ($studentsData as $data) {
            $u = User::firstOrCreate(
                ['email' => $data['email']],
                [
                    'name' => $data['name'],
                    'student_code' => $data['student_code'],
                    'password' => $password,
                    'role' => 'student',
                ]
            );
            if (! $u->student_code) {
                $u->update(['student_code' => $data['student_code']]);
            }
            if (! $u->hasVerifiedEmail()) {
                $u->markEmailAsVerified();
            }
            $students[] = $u;
        }

        // Các môn học mẫu; mã lớp dễ nhớ chỉ dùng khi chạy trên máy, vì ai có mã đều đăng ký được
        $code = fn (string $c) => $public ? [] : ['join_code' => $c];
        $ctdl = Course::firstOrCreate(
            ['code' => 'CTDL'],
            $code('CTDL2026') + ['name' => 'Cấu trúc dữ liệu và giải thuật', 'description' => 'Môn học thử nghiệm cho trợ lý học tập ảo.']
        );
        $csdl = Course::firstOrCreate(
            ['code' => 'CSDL'],
            $code('CSDL2026') + ['name' => 'Cơ sở dữ liệu', 'description' => 'Thiết kế lược đồ quan hệ, SQL và chuẩn hóa dữ liệu.']
        );
        $mmt = Course::firstOrCreate(
            ['code' => 'MMT'],
            $code('MMT2026') + ['name' => 'Mạng máy tính', 'description' => 'Mô hình OSI, TCP/IP, định tuyến và giao thức mạng.']
        );

        // Phân công giảng viên (admin quản lý toàn hệ thống)
        $ctdlLecturer = User::where('email', 'giangvien@tlht.test')->first();
        if ($ctdlLecturer) {
            $ctdl->users()->syncWithoutDetaching([$ctdlLecturer->id => ['role_in_course' => 'lecturer']]);
        }
        $ctdl->users()->syncWithoutDetaching([$lecturers['gv.oop@tlht.test']->id => ['role_in_course' => 'lecturer']]);
        $csdl->users()->syncWithoutDetaching([$lecturers['gv.csdl@tlht.test']->id => ['role_in_course' => 'lecturer']]);
        $mmt->users()->syncWithoutDetaching([$lecturers['gv.mmt@tlht.test']->id => ['role_in_course' => 'lecturer']]);

        // Gán sinh viên vào các môn học
        $allStudents = collect($students);
        if ($defaultStudent) {
            $allStudents->prepend($defaultStudent);
        }
        foreach ($allStudents->take(6) as $s) {
            $ctdl->users()->syncWithoutDetaching([$s->id => ['role_in_course' => 'student']]);
        }
        foreach ($allStudents->slice(0, 5) as $s) {
            $csdl->users()->syncWithoutDetaching([$s->id => ['role_in_course' => 'student']]);
        }
        foreach ($allStudents->slice(3, 6) as $s) {
            $mmt->users()->syncWithoutDetaching([$s->id => ['role_in_course' => 'student']]);
        }

        // Thông báo mẫu để sinh viên thấy ngay khi đăng nhập
        if (! $public && CourseAnnouncement::count() === 0) {
            CourseAnnouncement::create([
                'course_id' => $ctdl->id,
                'user_id' => $ctdlLecturer?->id,
                'title' => 'Ôn tập Chương 3: Các thuật toán sắp xếp',
                'content' => 'Các em đọc tài liệu Chương 3, sử dụng mục Hỏi đáp và làm thử bộ Trắc nghiệm 5 câu trước buổi học tuần này.',
                'is_pinned' => true,
            ]);
            CourseAnnouncement::create([
                'course_id' => $csdl->id,
                'user_id' => $lecturers['gv.csdl@tlht.test']->id,
                'title' => 'Hướng dẫn sử dụng Trợ lý học tập môn CSDL',
                'content' => 'Giảng viên sẽ cập nhật slide chương 1–4. Các câu hỏi thắc mắc có thể hỏi trực tiếp trợ lý hoặc lưu vào Sổ tay để ôn thi.',
                'is_pinned' => false,
            ]);
        }
    }
}
