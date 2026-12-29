<?php

/**
 * Điểm vào khi chạy trên Vercel (runtime vercel-php). Chạy bằng Laragon vẫn dùng public/index.php.
 * Trên Vercel chỉ thư mục /tmp ghi được, nên cache, view đã biên dịch và log được chuyển vào đó.
 */

use Illuminate\Http\Request;

define('LARAVEL_START', microtime(true));

$tmp = '/tmp/laravel';
foreach (['app/private', 'framework/cache/data', 'framework/sessions', 'framework/views', 'logs', 'bootstrap'] as $dir) {
    if (! is_dir("$tmp/$dir")) {
        @mkdir("$tmp/$dir", 0755, true);
    }
}

$env = [
    'LARAVEL_STORAGE_PATH' => $tmp,
    'VIEW_COMPILED_PATH' => "$tmp/framework/views",
    'APP_SERVICES_CACHE' => "$tmp/bootstrap/services.php",
    'APP_PACKAGES_CACHE' => "$tmp/bootstrap/packages.php",
    'APP_CONFIG_CACHE' => "$tmp/bootstrap/config.php",
    'APP_ROUTES_CACHE' => "$tmp/bootstrap/routes.php",
    'APP_EVENTS_CACHE' => "$tmp/bootstrap/events.php",
];
foreach ($env as $key => $value) {
    putenv("$key=$value");
    $_ENV[$key] = $_SERVER[$key] = $value;
}

require __DIR__.'/../vendor/autoload.php';

(require_once __DIR__.'/../bootstrap/app.php')->handleRequest(Request::capture());
