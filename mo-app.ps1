<#
  Mở Trợ lý học tập ảo trên máy Windows bất kỳ, không cần Laragon.
  Bấm đúp mo-app.bat. Lần đầu script tải PHP, MySQL (bản chạy trực tiếp, không cài vào Windows) vào thư mục .cong-cu,
  tạo CSDL và tài khoản mẫu; các lần sau chỉ mở app. Cần Internet và Python 3.12–3.15 bản 64-bit; nếu chưa có, script hỏi rồi cài Python 3.13.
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

# Tải vào tệp .tam rồi mới đổi tên: mạng nghẽn thì tự thử lại; bị ngắt thì tải tiếp phần còn thiếu, nếu máy chủ cho phép
function Get-File([string]$Url, [string]$File, [switch]$TaiTiep) {
    $resume = @(); if ($TaiTiep) { $resume = '-C', '-' }
    Invoke-Tool 'curl.exe' (@('-L', '--fail', '--progress-bar', '--connect-timeout', '20', '--speed-limit', '20000', '--speed-time', '15', '--retry', '8', '--retry-delay', '2') + $resume + @('-o', "$File.tam", $Url))
    Move-Item "$File.tam" $File -Force
}

function Get-Package([string]$Url, [string]$Sha256, [string]$File) {
    New-Item -ItemType Directory -Force (Split-Path $File) | Out-Null
    if (-not (Test-Path $File)) { Get-File $Url $File -TaiTiep }
    if ((Get-FileHash $File -Algorithm SHA256).Hash -ne $Sha256) {
        Remove-Item $File -Force
        throw "Tệp tải về từ $Url không đúng mã kiểm tra, hãy chạy lại."
    }
}

# Chạy một bước cài đặt nếu chưa có tệp $Done. Lần trước bị ngắt giữa chừng (còn tệp .dang-cai) thì xóa phần dở dang và làm lại
function Install-Once([string]$Dir, [string]$Done, [scriptblock]$Work) {
    $flag = "$Dir.dang-cai"
    $broken = Test-Path $flag
    if ((Test-Path $Done) -and -not $broken) { return }
    if ($broken -and (Test-Path $Dir)) { Remove-Item $Dir -Recurse -Force }
    New-Item -ItemType Directory -Force $Tools | Out-Null
    [IO.File]::WriteAllText($flag, '')
    & $Work
    Remove-Item $flag -Force
}

# Thư viện của AI Service có bản cài sẵn cho Python 3.12 đến 3.15, Windows 64-bit
$PyCheck = "import sys, sysconfig; sys.exit(not ((3, 12) <= sys.version_info[:2] <= (3, 15) and sysconfig.get_platform() == 'win-amd64' and not sysconfig.get_config_var('Py_GIL_DISABLED')))"
function Test-Python([string[]]$Command) {
    if (-not (Get-Command $Command[0] -ErrorAction SilentlyContinue)) { return $false }
    $old = $ErrorActionPreference; $ErrorActionPreference = 'SilentlyContinue'
    & $Command[0] @($Command | Select-Object -Skip 1) -c $PyCheck 2>$null | Out-Null
    $ok = $LASTEXITCODE -eq 0; $ErrorActionPreference = $old
    return $ok
}

function Find-Python {
    $list = @('py', '-3.13'), @('py', '-3.12'), @('py', '-3.14'), @('py', '-3.15'), @('python'), @("$env:LOCALAPPDATA\Programs\Python\Python313\python.exe"), @("$env:ProgramFiles\Python313\python.exe")
    foreach ($try in $list) { if (Test-Python $try) { return , $try } }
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
    if ($PSScriptRoot -match '[^\x20-\x7E]') { throw "MySQL không chạy được trong thư mục có dấu tiếng Việt. Hãy chuyển cả thư mục dự án sang đường dẫn không dấu (ví dụ C:\Do-An-1) rồi chạy lại. Thư mục hiện tại: $PSScriptRoot" }
    foreach ($port in @($CongWeb, $CongAI, $CongDb)) {
        if (Get-NetTCPConnection -LocalPort $port -State Listen -ErrorAction SilentlyContinue) {
            throw "Cổng $port đang bận. Nếu app đang mở ở cửa sổ khác thì dùng cửa sổ đó, hoặc tắt chương trình đang chiếm cổng."
        }
    }

    foreach ($dll in 'vcruntime140.dll', 'vcruntime140_1.dll', 'msvcp140.dll') {
        if (-not (Test-Path "$env:SystemRoot\System32\$dll")) { throw 'Máy thiếu Visual C++ Redistributable mà PHP và MySQL cần. Cài tại https://aka.ms/vs/17/release/vc_redist.x64.exe rồi chạy lại.' }
    }

    Install-Once "$Tools\php" $Php {
        Show-Step 'Tải PHP 8.3 (khoảng 33 MB)'
        Get-Package 'https://downloads.php.net/~windows/releases/archives/php-8.3.38-Win32-vs16-x64.zip' '302F54E27D56DF546F88ED684263D0197A5C2AA091FA09499125058A06D047A7' "$Tools\tai-ve\php.zip"
        New-Item -ItemType Directory -Force "$Tools\php" | Out-Null
        Invoke-Tool "$env:SystemRoot\System32\tar.exe" @('-xf', "$Tools\tai-ve\php.zip", '-C', "$Tools\php")
    }
    $ini = @("extension_dir=`"$Tools\php\ext`"", 'memory_limit=1G', 'upload_max_filesize=60M', 'post_max_size=64M', 'max_execution_time=0')
    $ini += 'curl', 'fileinfo', 'mbstring', 'openssl', 'pdo_mysql', 'zip' | ForEach-Object { "extension=$_" }
    [IO.File]::WriteAllLines($PhpIni, $ini, (New-Object Text.UTF8Encoding $false))

    Install-Once $MySql "$MySql\bin\mysqld.exe" {
        Show-Step 'Tải MySQL 8.4 (khoảng 250 MB)'
        Get-Package 'https://cdn.mysql.com/archives/mysql-8.4/mysql-8.4.7-winx64.zip' 'FD9BDBD4B5A878D31C8E4067078BD60665B1B3C4677FA1F099416D194B458AFF' "$Tools\tai-ve\mysql.zip"
        New-Item -ItemType Directory -Force $MySql | Out-Null
        Invoke-Tool "$env:SystemRoot\System32\tar.exe" @('-xf', "$Tools\tai-ve\mysql.zip", '-C', $MySql, '--strip-components=1', '--exclude=*/lib/debug/*', '--exclude=*.pdb')
    }

    $need = [IO.File]::ReadAllText("$Ai\requirements.txt")
    $mark = "$Tools\venv\da-cai.txt"
    # Danh sách thư viện đã đổi, hoặc bản Python cũ không còn dùng được, thì tạo lại môi trường
    $changed = (Test-Path $mark) -and [IO.File]::ReadAllText($mark) -ne $need
    if ((Test-Path "$Tools\venv") -and ($changed -or -not (Test-Python $Py))) { Remove-Item "$Tools\venv" -Recurse -Force }
    if (-not (Test-Path $mark)) {
        Show-Step 'Cài thư viện Python cho AI Service (lần đầu mất vài phút, đừng đóng cửa sổ)'
        Install-Once "$Tools\venv" $Py {
            $found = Find-Python
            if (-not $found -and (Get-Command winget -ErrorAction SilentlyContinue)) {
                Write-Host 'Máy chưa có Python 3.12 đến 3.15 bản 64-bit.' -ForegroundColor Yellow
                Read-Host 'Nhấn Enter để tải và cài Python 3.13 từ python.org, song song với bản đang có (đóng cửa sổ này nếu muốn tự cài)' | Out-Null
                winget install --id Python.Python.3.13 -e --source winget --architecture x64 --scope user | Out-Host
                $found = Find-Python
            }
            if (-not $found) { throw 'Chưa có Python phù hợp. Vào https://www.python.org/downloads/windows, tải Python 3.13 bản "Windows installer (64-bit)", cài xong chạy lại.' }
            Invoke-Tool $found[0] (@($found | Select-Object -Skip 1) + @('-m', 'venv', "$Tools\venv"))
        }
        Invoke-Tool $Py @('-m', 'pip', 'install', '-q', '--disable-pip-version-check', '-r', "$Ai\requirements.txt")
        [IO.File]::WriteAllText($mark, $need)
    }

    if (-not (Test-Path "$Web\vendor\autoload.php")) {
        Show-Step 'Cài thư viện PHP (composer install)'
        Get-File 'https://github.com/composer/composer/releases/latest/download/composer.phar' "$Tools\composer.phar"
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
    Install-Once $Data "$Data\mysql.ibd" { Invoke-Tool $mysqld @("--defaults-file=$Tools\my.ini", '--initialize-insecure') }
    $mysqlProc = Start-Process $mysqld "--defaults-file=`"$Tools\my.ini`"" -WindowStyle Hidden -PassThru
    $ready = $false
    for ($i = 0; $i -lt 60 -and -not $ready -and -not $mysqlProc.HasExited; $i++) {
        Start-Sleep -Milliseconds 700
        cmd /c "`"$MySql\bin\mysqladmin.exe`" `"--defaults-file=$Tools\my.ini`" ping > nul 2>&1"
        $ready = $LASTEXITCODE -eq 0
    }
    if (-not $ready) { throw "MySQL không khởi động được. Xem nhật ký: tệp .err trong $Data" }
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
