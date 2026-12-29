<#
  Mở Trợ lý học tập ảo trên máy Windows bất kỳ, không cần Laragon.
  Bấm đúp mo-app.bat. Lần đầu script tải PHP, MySQL (bản chạy trực tiếp, không cài vào Windows) vào thư mục .cong-cu,
  tạo CSDL và tài khoản mẫu; các lần sau chỉ mở app. Cần có sẵn Python 3.11 trở lên và Internet (để gọi Gemini).
  Xóa thư mục .cong-cu là gỡ sạch, kèm toàn bộ dữ liệu đã nhập khi chạy bằng script này.
#>
param([int]$CongWeb = 8000, [int]$CongAI = 8001, [int]$CongDb = 3307, [switch]$KhongMoTrinhDuyet)

$ErrorActionPreference = 'Stop'
[Console]::OutputEncoding = [Text.Encoding]::UTF8
$Web = Join-Path $PSScriptRoot 'tro-ly-hoc-tap'
$Ai = Join-Path $PSScriptRoot 'ai-service'
$Tools = Join-Path $PSScriptRoot '.cong-cu'
$Php = "$Tools\php\php.exe"; $PhpIni = "$Tools\php\php.ini"
$MySql = "$Tools\mysql"; $Data = "$Tools\mysql-data"; $Py = "$Tools\venv\Scripts\python.exe"
$started = @()

function Show-Step($text) { Write-Host "== $text" -ForegroundColor Cyan }

# Chạy lệnh ngoài và dừng lại nếu lệnh báo lỗi
function Invoke-Tool([string]$Exe, [string[]]$Arguments, [string]$Dir = $PSScriptRoot) {
    Push-Location $Dir
    $old = $ErrorActionPreference; $ErrorActionPreference = 'Continue'
    try { & $Exe @Arguments; $code = $LASTEXITCODE } finally { $ErrorActionPreference = $old; Pop-Location }
    if ($code -ne 0) { throw "Lệnh bị lỗi (mã $code): $(Split-Path $Exe -Leaf) $($Arguments -join ' ')" }
}

function Get-Package([string]$Url, [string]$Sha256, [string]$File) {
    New-Item -ItemType Directory -Force (Split-Path $File) | Out-Null
    if (-not (Test-Path $File)) { Invoke-Tool 'curl.exe' @('-L', '--fail', '--progress-bar', '-o', $File, $Url) }
    if ((Get-FileHash $File -Algorithm SHA256).Hash -ne $Sha256) {
        Remove-Item $File -Force
        throw "Tệp tải về từ $Url không đúng mã kiểm tra, hãy chạy lại."
    }
}

function Wait-Url([string]$Url, [hashtable]$Headers, [Diagnostics.Process]$Process, [string]$Name, [string]$Log) {
    for ($i = 0; $i -lt 60; $i++) {
        if ($Process.HasExited) { break }
        try { Invoke-WebRequest $Url -Headers $Headers -UseBasicParsing -TimeoutSec 10 | Out-Null; return } catch { Start-Sleep -Milliseconds 700 }
    }
    throw "$Name không khởi động được. Xem nhật ký: $Log"
}

function Set-EnvLine([string]$File, [string]$Name, [string]$Value) {
    $lines = @([IO.File]::ReadAllLines($File) | Where-Object { $_ -notmatch "^$Name=" }) + "$Name=$Value"
    [IO.File]::WriteAllLines($File, $lines, (New-Object Text.UTF8Encoding $false))
}

try {
    foreach ($port in @($CongWeb, $CongAI, $CongDb)) {
        if (Get-NetTCPConnection -LocalPort $port -State Listen -ErrorAction SilentlyContinue) {
            throw "Cổng $port đang bận. Nếu app đang mở ở cửa sổ khác thì dùng cửa sổ đó, hoặc tắt chương trình đang chiếm cổng."
        }
    }

    if (-not (Test-Path $Php)) {
        Show-Step 'Tải PHP 8.3 (khoảng 33 MB)'
        Get-Package 'https://downloads.php.net/~windows/releases/archives/php-8.3.38-Win32-vs16-x64.zip' '302F54E27D56DF546F88ED684263D0197A5C2AA091FA09499125058A06D047A7' "$Tools\tai-ve\php.zip"
        New-Item -ItemType Directory -Force "$Tools\php" | Out-Null
        Invoke-Tool "$env:SystemRoot\System32\tar.exe" @('-xf', "$Tools\tai-ve\php.zip", '-C', "$Tools\php")
    }
    $ini = @("extension_dir=`"$Tools\php\ext`"", 'memory_limit=1G', 'upload_max_filesize=60M', 'post_max_size=64M', 'max_execution_time=0')
    $ini += 'curl', 'fileinfo', 'mbstring', 'openssl', 'pdo_mysql', 'zip' | ForEach-Object { "extension=$_" }
    [IO.File]::WriteAllLines($PhpIni, $ini, (New-Object Text.UTF8Encoding $false))

    if (-not (Test-Path "$MySql\bin\mysqld.exe")) {
        Show-Step 'Tải MySQL 8.4 (khoảng 250 MB)'
        Get-Package 'https://cdn.mysql.com/archives/mysql-8.4/mysql-8.4.7-winx64.zip' 'FD9BDBD4B5A878D31C8E4067078BD60665B1B3C4677FA1F099416D194B458AFF' "$Tools\tai-ve\mysql.zip"
        New-Item -ItemType Directory -Force $MySql | Out-Null
        Invoke-Tool "$env:SystemRoot\System32\tar.exe" @('-xf', "$Tools\tai-ve\mysql.zip", '-C', $MySql, '--strip-components=1', '--exclude=*/lib/debug/*', '--exclude=*.pdb')
    }

    $need = [IO.File]::ReadAllText("$Ai\requirements.txt")
    $mark = "$Tools\venv\da-cai.txt"
    if (-not (Test-Path $mark) -or [IO.File]::ReadAllText($mark) -ne $need) {
        Show-Step 'Cài thư viện Python cho AI Service'
        if (-not (Test-Path $Py)) {
            $found = $null
            foreach ($try in @(@('py', '-3.13'), @('py', '-3.12'), @('py', '-3'), @('python'))) {
                if (-not (Get-Command $try[0] -ErrorAction SilentlyContinue)) { continue }
                $old = $ErrorActionPreference; $ErrorActionPreference = 'SilentlyContinue'
                & $try[0] @($try | Select-Object -Skip 1) -c 'import sys; sys.exit(sys.version_info < (3, 11))' 2>$null
                $ok = $LASTEXITCODE -eq 0; $ErrorActionPreference = $old
                if ($ok) { $found = $try; break }
            }
            if (-not $found) { throw 'Chưa có Python 3.11 trở lên. Cài tại https://www.python.org/downloads (nhớ chọn Add to PATH) rồi chạy lại.' }
            Invoke-Tool $found[0] (@($found | Select-Object -Skip 1) + @('-m', 'venv', "$Tools\venv"))
        }
        Invoke-Tool $Py @('-m', 'pip', 'install', '-q', '--disable-pip-version-check', '-r', "$Ai\requirements.txt")
        [IO.File]::WriteAllText($mark, $need)
    }

    if (-not (Test-Path "$Web\vendor\autoload.php")) {
        Show-Step 'Cài thư viện PHP (composer install)'
        Invoke-Tool 'curl.exe' @('-L', '--fail', '-sS', '-o', "$Tools\composer.phar", 'https://getcomposer.org/download/latest-stable/composer.phar')
        Invoke-Tool $Php @('-c', $PhpIni, "$Tools\composer.phar", 'install', '--no-interaction', '--no-progress') $Web
    }
    if (-not (Test-Path "$Web\public\build\manifest.json")) {
        Show-Step 'Đóng gói giao diện (cần Node.js)'
        if (-not (Get-Command npm.cmd -ErrorAction SilentlyContinue)) { throw 'Chưa có Node.js. Cài bản LTS tại https://nodejs.org rồi chạy lại.' }
        Invoke-Tool 'npm.cmd' @('ci') $Web
        Invoke-Tool 'npm.cmd' @('run', 'build') $Web
    }

    foreach ($dir in @($Web, $Ai)) { if (-not (Test-Path "$dir\.env")) { Copy-Item "$dir\.env.example" "$dir\.env" } }
    if ([IO.File]::ReadAllText("$Web\.env") -notmatch '(?m)^APP_KEY=base64:') { Invoke-Tool $Php @('-c', $PhpIni, 'artisan', 'key:generate', '--force', '-q') $Web }
    if ([IO.File]::ReadAllText("$Ai\.env") -notmatch '(?m)^GEMINI_API_KEY=\S+') {
        Write-Host 'AI cần Gemini API key (miễn phí, tạo tại https://aistudio.google.com/apikey). Key chỉ lưu trong ai-service\.env trên máy này.'
        $secure = Read-Host 'Dán Gemini API key rồi Enter (bỏ trống: vẫn mở app nhưng chưa hỏi đáp được)' -AsSecureString
        $key = (New-Object Net.NetworkCredential('', $secure)).Password.Trim()
        if ($key) { Set-EnvLine "$Ai\.env" 'GEMINI_API_KEY' $key }
    }

    # Cấu hình riêng cho lần chạy này, ưu tiên hơn hai tệp .env nên không sửa cấu hình Laragon có sẵn
    $key = [Guid]::NewGuid().ToString('N') + [Guid]::NewGuid().ToString('N')
    $db = "mysql://root:@127.0.0.1:$CongDb/tro_ly_hoc_tap"
    $vars = @{
        APP_URL = "http://127.0.0.1:$CongWeb"; APP_LOCALE = 'vi'; DB_CONNECTION = 'mysql'; DB_URL = $db; DATABASE_URL = $db; DB_SSL = 'false'
        SESSION_DRIVER = 'database'; CACHE_STORE = 'database'; QUEUE_CONNECTION = 'sync'
        AI_SERVICE_URL = "http://127.0.0.1:$CongAI"; AI_INTERNAL_KEY = $key; INTERNAL_KEY = $key
        VECTOR_STORE = 'mysql'; EMBED_MODEL = 'gemini-embedding-001'; RERANK_ENABLED = 'false'; PYTHONUTF8 = '1'
    }
    foreach ($name in $vars.Keys) { Set-Item "env:$name" $vars[$name] }

    Show-Step 'Bật MySQL'
    $mysqld = "$MySql\bin\mysqld.exe"
    $my = "[mysqld]`nbasedir=$MySql`ndatadir=$Data`nport=$CongDb`nbind-address=127.0.0.1`nmysqlx=0`n[client]`nport=$CongDb`nhost=127.0.0.1`nuser=root`n" -replace '\\', '/'
    [IO.File]::WriteAllText("$Tools\my.ini", $my, (New-Object Text.UTF8Encoding $false))
    if (-not (Test-Path "$Data\mysql.ibd")) { Invoke-Tool $mysqld @("--defaults-file=$Tools\my.ini", '--initialize-insecure') }
    $mysqlProc = Start-Process $mysqld "--defaults-file=`"$Tools\my.ini`"" -WindowStyle Hidden -PassThru
    $ready = $false
    for ($i = 0; $i -lt 60 -and -not $ready -and -not $mysqlProc.HasExited; $i++) {
        Start-Sleep -Milliseconds 700
        cmd /c "`"$MySql\bin\mysqladmin.exe`" `"--defaults-file=$Tools\my.ini`" ping > nul 2>&1"
        $ready = $LASTEXITCODE -eq 0
    }
    if (-not $ready) { throw 'MySQL không khởi động được. Nếu máy mới cài Windows, hãy cài Visual C++ Redistributable: https://aka.ms/vs/17/release/vc_redist.x64.exe' }
    $client = "$MySql\bin\mysql.exe"
    Invoke-Tool $client @("--defaults-file=$Tools\my.ini", '-e', 'CREATE DATABASE IF NOT EXISTS tro_ly_hoc_tap CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci')
    Invoke-Tool $Php @('-c', $PhpIni, 'artisan', 'migrate', '--force', '-q') $Web
    $users = Invoke-Tool $client @("--defaults-file=$Tools\my.ini", '-N', '-e', 'SELECT COUNT(*) FROM tro_ly_hoc_tap.users')
    if ([int]$users -eq 0) { Invoke-Tool $Php @('-c', $PhpIni, 'artisan', 'db:seed', '--force', '-q') $Web }

    Show-Step 'Bật AI Service và website'
    $aiLog = "$Tools\ai-service.log"; $webLog = "$Tools\website.log"
    $aiProc = Start-Process $Py "-m uvicorn app.main:app --host 127.0.0.1 --port $CongAI" -WorkingDirectory $Ai -WindowStyle Hidden -PassThru -RedirectStandardError $aiLog
    $started += $aiProc
    $router = "$Web\vendor\laravel\framework\src\Illuminate\Foundation\resources\server.php"
    $webProc = Start-Process $Php "-c `"$PhpIni`" -S 127.0.0.1:$CongWeb -t . `"$router`"" -WorkingDirectory "$Web\public" -WindowStyle Hidden -PassThru -RedirectStandardError $webLog
    $started += $webProc
    Wait-Url "http://127.0.0.1:$CongAI/health" @{ 'X-Internal-Key' = $key } $aiProc 'AI Service' $aiLog
    Wait-Url "http://127.0.0.1:$CongWeb/up" @{} $webProc 'Website' $webLog

    Write-Host "`nApp đã mở: http://127.0.0.1:$CongWeb" -ForegroundColor Green
    Write-Host 'Tài khoản mẫu (mật khẩu: password)'
    Write-Host '   admin@tlht.test       quản trị viên'
    Write-Host '   giangvien@tlht.test   giảng viên'
    Write-Host '   sinhvien@tlht.test    sinh viên'
    if (-not $KhongMoTrinhDuyet) { Start-Process "http://127.0.0.1:$CongWeb" }
    Read-Host "`nGiữ cửa sổ này khi dùng app. Nhấn Enter để tắt app" | Out-Null
}
catch { Write-Host "`n[LỖI] $($_.Exception.Message)" -ForegroundColor Red; $failed = $true }
finally {
    foreach ($p in $started) { if (-not $p.HasExited) { Stop-Process -Id $p.Id -Force -ErrorAction SilentlyContinue } }
    if ($mysqlProc -and -not $mysqlProc.HasExited) {
        cmd /c "`"$MySql\bin\mysqladmin.exe`" `"--defaults-file=$Tools\my.ini`" shutdown > nul 2>&1"
        $mysqlProc.WaitForExit(20000) | Out-Null
    }
}
if ($failed) { exit 1 }
