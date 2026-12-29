<?php

/*
 * Trình cài đặt chạy một lần trên InfinityFree (hosting không có dòng lệnh).
 * deploy-infinityfree.ps1 điền khóa, tải lên public/cai-dat.php rồi mở trong trình duyệt. Làm lần lượt:
 * giải nén các gói trong goi-cai-dat/ (mỗi lượt vài giây rồi tự tải lại trang), tạo bảng, tạo quản trị viên, xóa các gói và chính tệp này.
 */
const KHOA = '{{KHOA}}'; // sha256 của khóa trong địa chỉ
$khoa = (string) ($_GET['khoa'] ?? '');
if (! hash_equals(KHOA, hash('sha256', $khoa))) {
    http_response_code(404);
    exit;
}
header('Content-Type: text/html; charset=UTF-8');
header('Cache-Control: no-store');
header('Referrer-Policy: no-referrer'); // không để lộ khóa khi bấm sang trang khác
$root = dirname(__DIR__);
$dir = $root.'/goi-cai-dat';

function trang(string $title, string $html, ?string $next = null): never
{
    echo '<!doctype html><html lang="vi"><meta charset="utf-8"><meta name="viewport" content="width=device-width">'
        .($next ? '<meta http-equiv="refresh" content="1;url='.htmlspecialchars($next).'">' : '')
        .'<title>Cài đặt Trợ lý học tập ảo</title><body style="font:16px/1.6 system-ui;max-width:40rem;margin:4rem auto;padding:0 1rem">'
        ."<h1 style=\"font-size:1.4rem\">$title</h1>$html</body></html>";
    exit;
}

/** Sửa hoặc xóa (giá trị null) một dòng trong .env. */
function datEnv(string $file, string $key, ?string $value): void
{
    $lines = array_filter(file($file, FILE_IGNORE_NEW_LINES), fn ($l) => ! str_starts_with($l, "$key="));
    if ($value !== null) {
        $lines[] = "$key=$value";
    }
    file_put_contents($file, implode("\n", $lines)."\n");
}

try {
    if (PHP_VERSION_ID < 80200) {
        throw new RuntimeException('Hosting đang dùng PHP '.PHP_VERSION.'. Vào Control Panel > PHP Config, chọn PHP 8.3 trở lên rồi tải lại trang này.');
    }
    if (! class_exists('ZipArchive')) {
        throw new RuntimeException('PHP trên hosting thiếu ZipArchive nên không giải nén được.');
    }

    // 1. Giải nén
    $zips = glob("$dir/*.zip");
    sort($zips);
    $phan = (int) ($_GET['phan'] ?? 0);
    $tu = (int) ($_GET['tu'] ?? 0);
    if ($phan < count($zips)) {
        $het = microtime(true) + 6;
        $zip = new ZipArchive;
        if ($zip->open($zips[$phan]) !== true) {
            throw new RuntimeException('Gói '.basename($zips[$phan]).' bị hỏng khi tải lên, hãy chạy lại script.');
        }
        $tong = $zip->numFiles;
        while ($tu < $tong && microtime(true) < $het) {
            $names = [];
            for ($i = $tu; $i < min($tu + 50, $tong); $i++) {
                $names[] = $zip->getNameIndex($i);
            }
            if (! $zip->extractTo($root, $names)) {
                throw new RuntimeException('Không ghi được tệp vào hosting (có thể đã hết số tệp cho phép).');
            }
            $tu += 50;
        }
        $xong = $tu >= $tong;
        trang('Đang giải nén…', sprintf('<p>Gói %d/%d: %d/%d tệp. Trang tự chuyển, đừng đóng.</p>', $phan + 1, count($zips), min($tu, $tong), $tong),
            '?'.http_build_query(['khoa' => $khoa, 'phan' => $xong ? $phan + 1 : $phan, 'tu' => $xong ? 0 : $tu]));
    }

    // 2. Tạo bảng và quản trị viên
    foreach (['storage/framework/views', 'storage/framework/cache/data', 'storage/framework/sessions', 'storage/logs', 'storage/app/private', 'bootstrap/cache'] as $d) {
        is_dir("$root/$d") || mkdir("$root/$d", 0755, true);
    }
    foreach (array_merge(glob("$root/bootstrap/cache/*.php"), glob("$root/storage/framework/views/*.php")) as $f) {
        unlink($f); // bản lưu tạm của lần cài trước
    }
    if (function_exists('opcache_reset')) {
        @opcache_reset();
    }
    // Hosting nhận https ở máy chủ phía trước: chỉ khi đó mới tin header X-Forwarded-Proto
    if (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https' && in_array(strtolower($_SERVER['HTTPS'] ?? 'off'), ['', 'off'])) {
        datEnv("$root/.env", 'TRUSTED_PROXIES', '*');
    }

    require "$root/vendor/autoload.php";
    $app = require "$root/bootstrap/app.php";
    $artisan = $app->make(Illuminate\Contracts\Console\Kernel::class);
    if ($artisan->call('app:install') !== 0) {
        throw new RuntimeException($artisan->output());
    }
    $nhatKy = $artisan->output();
    if ($thu = (string) env('MAIL_THU')) { // vừa đổi Gmail: gửi một thư thử tới chính Gmail đó
        ini_set('default_socket_timeout', '20');
        $artisan->call('mail:test', ['to' => $thu]);
        $nhatKy .= $artisan->output();
    }

    // 3. Dọn dẹp: mật khẩu ban đầu đã được băm trong CSDL nên không giữ lại trong .env
    datEnv("$root/.env", 'ADMIN_PASSWORD', null);
    datEnv("$root/.env", 'DEMO_PASSWORD', null);
    datEnv("$root/.env", 'MAIL_THU', null);
    array_map('unlink', $zips);
    @rmdir($dir);
    unlink(__FILE__);
    trang('Đã cài xong', '<p>Bảng dữ liệu và tài khoản quản trị viên đã sẵn sàng. Trình cài đặt đã tự xóa.</p>'
        .'<pre style="white-space:pre-wrap;background:#f1f5f9;padding:1rem">'.htmlspecialchars(trim($nhatKy)).'</pre><p><a href="/login">Mở trang đăng nhập</a></p>');
} catch (Throwable $e) {
    $msg = $e->getMessage();
    $goiY = str_contains($msg, 'SQLSTATE[HY000] [1045]') || str_contains($msg, 'SQLSTATE[HY000] [2002]') || str_contains($msg, 'SQLSTATE[HY000] [1044]') || str_contains($msg, 'SQLSTATE[HY000] [1049]')
        ? '<p>Không vào được MySQL: xem lại máy chủ MySQL, tên cơ sở dữ liệu và mật khẩu ở mục MySQL Databases, rồi chạy lại script.</p>' : '';
    trang('Chưa cài được', $goiY.'<pre style="white-space:pre-wrap;background:#f1f5f9;padding:1rem">'.htmlspecialchars($msg).'</pre><p>Sửa xong thì tải lại trang này.</p>');
}
