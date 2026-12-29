<?php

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
