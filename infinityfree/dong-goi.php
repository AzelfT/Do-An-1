<?php

/*
 * Đóng gói website thành các tệp zip nhỏ để tải lên InfinityFree (mỗi tệp tối đa 10 MB).
 * Dùng bởi deploy-infinityfree.ps1:  php dong-goi.php <thư mục tro-ly-hoc-tap> <thư mục vendor bản chạy thật, - để bỏ qua> <nơi ghi zip>
 */
[, $web, $vendor, $out] = $argv;
const TOI_DA_THO = 12 * 1024 * 1024; // dung lượng trước khi nén của một gói
const TOI_DA_ZIP = 10 * 1000 * 1000;
const TOI_DA_MA = 1000 * 1000; // InfinityFree tự xóa tệp PHP, HTML, JS lớn hơn 1 MB

/** @return Generator<string, string> tên trong gói => đường dẫn thật */
function tep(string $dir, string $prefix): Generator
{
    $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS));
    foreach ($it as $f) {
        yield $prefix.'/'.str_replace('\\', '/', substr($f->getPathname(), strlen($dir) + 1)) => $f->getPathname();
    }
}

function dongGoi(iterable $files, string $out, string $name): void
{
    $zip = null;
    $n = $size = 0;
    foreach ($files as $entry => $path) {
        $bytes = filesize($path);
        if ($bytes > TOI_DA_MA && preg_match('/\.(php|html?|js)$/i', $entry)) {
            throw new RuntimeException("Tệp $entry lớn hơn 1 MB, InfinityFree sẽ tự xóa.");
        }
        if (! $zip || $size + $bytes > TOI_DA_THO) {
            $zip?->close();
            $zip = new ZipArchive;
            $zip->open(sprintf('%s/%s-%02d.zip', $out, $name, ++$n), ZipArchive::CREATE | ZipArchive::OVERWRITE);
            $size = 0;
        }
        $zip->addFromString($entry, file_get_contents($path));
        $size += $bytes;
    }
    $zip?->close();
}

array_map('unlink', glob("$out/*.zip"));
$bo = ['bootstrap/cache/', 'public/hot', 'public/storage', 'database/database.sqlite'];
dongGoi((function () use ($web, $bo) {
    foreach (['app', 'bootstrap', 'config', 'database', 'lang', 'public', 'resources/views', 'routes'] as $dir) {
        foreach (tep("$web/$dir", $dir) as $entry => $path) {
            if (! array_filter($bo, fn ($b) => str_starts_with($entry, $b))) {
                yield $entry => $path;
            }
        }
    }
    foreach (['artisan', 'composer.json', 'composer.lock'] as $f) {
        yield $f => "$web/$f";
    }
})(), $out, '1-ma-nguon');
if ($vendor !== '-') {
    dongGoi(tep($vendor, 'vendor'), $out, '2-thu-vien');
}

foreach (glob("$out/*.zip") as $zip) {
    if (filesize($zip) > TOI_DA_ZIP) {
        throw new RuntimeException(basename($zip).' lớn hơn 10 MB.');
    }
    printf("   %s  %.1f MB\n", basename($zip), filesize($zip) / 1e6);
}
