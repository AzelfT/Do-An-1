<?php

use App\Models\User;
use Database\Seeders\DemoAccountsSeeder;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Mail;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Kiểm tra cấu hình gửi mail: php artisan mail:test ten@vlute.edu.vn
Artisan::command('mail:test {to}', function (string $to) {
    $host = config('mail.mailers.smtp.host').':'.config('mail.mailers.smtp.port');
    $this->info("Gửi thử tới {$to} qua {$host} (từ ".config('mail.from.address').') ...');
    try {
        Mail::raw("Email thử nghiệm từ Trợ lý học tập ảo - VLUTE.\nNếu bạn nhận được email này, chức năng gửi mail (đặt lại mật khẩu) đã hoạt động.", function ($m) use ($to) {
            $m->to($to)->subject('Thử gửi email - Trợ lý học tập ảo');
        });
        $this->info('Đã gửi thành công. Kiểm tra hộp thư đến (và thư mục Spam/Quảng cáo).');
    } catch (Throwable $e) {
        $msg = $e->getMessage();
        $this->error('Gửi thất bại: '.$msg);
        if (str_contains($msg, '535') || str_contains($msg, 'Username and Password not accepted')) {
            $this->warn('→ Sai Gmail hoặc App Password. App Password là 16 ký tự tạo ở myaccount.google.com/apppasswords (không phải mật khẩu Gmail).');
        } elseif (str_contains($msg, 'Connection could not be established') || str_contains($msg, 'timed out')) {
            $this->warn('→ Không kết nối được máy chủ SMTP: kiểm tra Internet, tường lửa, MAIL_HOST và MAIL_PORT.');
        }

        return 1;
    }
})->purpose('Gửi một email thử để kiểm tra cấu hình SMTP');

/*
 * Cài đặt trên máy chủ: chạy migration rồi tạo tài khoản quản trị viên từ biến môi trường ADMIN_EMAIL, ADMIN_PASSWORD.
 * Có DEMO_PASSWORD thì tạo thêm 3 môn, 3 giảng viên và 7 sinh viên mẫu dùng mật khẩu đó. Chạy lại nhiều lần không tạo trùng.
 */
Artisan::command('app:install', function () {
    if ($this->call('migrate', ['--force' => true]) !== 0) {
        return 1;
    }

    if (! User::where('role', 'admin')->exists()) {
        [$email, $password] = [(string) env('ADMIN_EMAIL'), (string) env('ADMIN_PASSWORD')];
        if (! filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($password) < 8) {
            $this->error('Chưa có quản trị viên: hãy đặt ADMIN_EMAIL và ADMIN_PASSWORD (ít nhất 8 ký tự).');

            return 1;
        }
        User::create(['name' => 'Quản trị viên', 'email' => strtolower($email), 'role' => 'admin', 'password' => $password])->markEmailAsVerified();
        $this->info("Đã tạo tài khoản quản trị viên: {$email}");
    }

    $demo = (string) env('DEMO_PASSWORD');
    if (strlen($demo) >= 8) {
        $before = User::count();
        app(DemoAccountsSeeder::class)->run($demo);
        $this->info('Đã tạo '.(User::count() - $before).' tài khoản giảng viên và sinh viên mẫu');
    }

    return 0;
})->purpose('Tạo bảng và tài khoản quản trị viên khi triển khai lên máy chủ');
