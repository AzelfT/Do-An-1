<#
  Đưa Trợ lý học tập ảo lên mạng: website và MySQL ở InfinityFree, AI Service ở Vercel (cả hai đều miễn phí).

  Lần đầu:             powershell -ExecutionPolicy Bypass -File .\deploy-infinityfree.ps1
  Sau khi chỉ sửa mã:  powershell -ExecutionPolicy Bypass -File .\deploy-infinityfree.ps1 -ChiCapNhat
  Đổi Gmail gửi thư:   powershell -ExecutionPolicy Bypass -File .\deploy-infinityfree.ps1 -DoiGmail ten@gmail.com
  Thêm tài khoản mẫu:  powershell -ExecutionPolicy Bypass -File .\deploy-infinityfree.ps1 -ThemMau   (3 giảng viên, 7 sinh viên)

  Chuẩn bị trên InfinityFree (https://dash.infinityfree.com): tạo hosting account và một cơ sở dữ liệu MySQL.
  Script hỏi các thông tin đó cùng Gemini API key và tài khoản quản trị viên. Mật khẩu và key được gửi thẳng lên hai máy chủ,
  không ghi vào thư mục dự án. MySQL của InfinityFree chỉ mở cho website nên AI Service không nối CSDL (VECTOR_STORE=none).
#>
param(
    [string]$TenMien = '',
    [string]$TaiKhoan = '',
    [string]$DbHost = '',
    [string]$DbName = '',
    [string]$TenAI = 'tro-ly-hoc-tap-ai',
    [string]$DoiGmail = '',
    [switch]$ThemMau,
    [switch]$ChiCapNhat
)

$ErrorActionPreference = 'Stop'
$WebDir = Join-Path $PSScriptRoot 'tro-ly-hoc-tap'
$AiDir = Join-Path $PSScriptRoot 'ai-service'
$Mau = Join-Path $PSScriptRoot 'infinityfree'
$Tools = Join-Path $PSScriptRoot '.cong-cu'
$Goi = Join-Path $Tools 'goi-web'
$FtpHost = 'ftpupload.net'
[Net.ServicePointManager]::SecurityProtocol = [Net.SecurityProtocolType]::Tls12
[Console]::OutputEncoding = [Text.Encoding]::UTF8
$OutputEncoding = New-Object Text.UTF8Encoding $false
[Console]::InputEncoding = $OutputEncoding # không có dòng này PowerShell 5.1 chèn BOM vào stdin của curl

function Show-Step($text) { Write-Host "`n== $text" -ForegroundColor Cyan }

function Stop-Deploy($text) { Write-Host "`n[LỖI] $text" -ForegroundColor Red; exit 1 }

# Chạy lệnh ngoài; PowerShell 5.1 không được coi dòng thông báo trên stderr là lỗi
function Invoke-Tool([string]$Dir, [string]$Exe, [string[]]$Arguments) {
    Push-Location $Dir
    $old = $ErrorActionPreference; $ErrorActionPreference = 'Continue'
    try { & $Exe @Arguments } finally { $ErrorActionPreference = $old; Pop-Location }
}

function Read-Secret([string]$Prompt) {
    $secure = Read-Host $Prompt -AsSecureString
    $ptr = [Runtime.InteropServices.Marshal]::SecureStringToBSTR($secure)
    try { return [Runtime.InteropServices.Marshal]::PtrToStringBSTR($ptr).Trim() }
    finally { [Runtime.InteropServices.Marshal]::ZeroFreeBSTR($ptr) }
}

function New-Key([int]$Bytes) {
    $buffer = New-Object byte[] $Bytes
    $rng = [Security.Cryptography.RandomNumberGenerator]::Create()
    $rng.GetBytes($buffer); $rng.Dispose()
    return [Convert]::ToBase64String($buffer)
}

# Giá trị đi qua stdin (không nằm trên dòng lệnh) và không kèm ký tự xuống dòng
function Set-VercelEnv([string]$Dir, [Collections.IDictionary]$Values) {
    foreach ($name in $Values.Keys) {
        $tmp = [IO.Path]::GetTempFileName(); $log = [IO.Path]::GetTempFileName()
        try {
            [IO.File]::WriteAllText($tmp, [string]$Values[$name], (New-Object Text.UTF8Encoding $false))
            Push-Location $Dir
            cmd /c "vercel.cmd env add $name production --force --yes < `"$tmp`" > `"$log`" 2>&1"
            $code = $LASTEXITCODE
            Pop-Location
            if ($code -ne 0) { Get-Content $log -Encoding UTF8 | Write-Host; Stop-Deploy "Không đặt được biến $name trên Vercel." }
            Write-Host "   $name"
        }
        finally { Remove-Item $tmp, $log -Force -ErrorAction SilentlyContinue }
    }
}

function Publish-Project([string]$Dir) {
    $out = Invoke-Tool $Dir 'vercel.cmd' @('deploy', '--prod', '--yes')
    $code = $LASTEXITCODE
    $url = [regex]::Matches(($out -join "`n"), 'https://[a-z0-9-]+\.vercel\.app') | Select-Object -First 1
    if ($code -ne 0 -or -not $url) { Stop-Deploy "Deploy thư mục $Dir chưa thành công, xem thông báo phía trên." }
    # Tên miền chính thức ngắn hơn địa chỉ của từng lần deploy (địa chỉ đó bị Vercel yêu cầu đăng nhập)
    $log = [IO.Path]::GetTempFileName()
    try {
        Push-Location $Dir
        cmd /c "vercel.cmd inspect $($url.Value) > `"$log`" 2>&1"
        Pop-Location
        $text = [IO.File]::ReadAllText($log)
    }
    finally { Remove-Item $log -Force -ErrorAction SilentlyContinue }
    $all = [regex]::Matches($text, 'https://[a-z0-9-]+\.vercel\.app') | ForEach-Object { $_.Value }
    return @(@($all) + $url.Value | Where-Object { $_ } | Sort-Object { $_.Length } -Unique)
}

# Thử lần lượt các địa chỉ của project cho tới khi có trang trả lời đúng
function Find-LiveUrl([string[]]$Urls, [string]$Path, [string]$Expect, [hashtable]$Headers = @{}) {
    for ($try = 1; $try -le 4; $try++) {
        foreach ($url in $Urls) {
            try {
                $r = Invoke-WebRequest -Uri "$url$Path" -Headers $Headers -UseBasicParsing -TimeoutSec 60
                if ($r.Content -match $Expect) { return $url }
                $script:LastError = "$url$Path trả về nội dung khác mong đợi"
            }
            catch { $script:LastError = "$url$Path : $($_.Exception.Message)" }
        }
        Start-Sleep -Seconds 5
    }
    return $null
}

# Đặt giá trị vào tệp cấu hình của curl / .env, giữ nguyên các ký tự đặc biệt
function ConvertTo-CurlValue([string]$Text) { return '"' + $Text.Replace('\', '\\').Replace('"', '\"') + '"' }
function ConvertTo-EnvValue([string]$Text) { return '"' + $Text.Replace('\', '\\').Replace('"', '\"').Replace('$', '\$') + '"' }

# FTP có mã hóa TLS bằng curl có sẵn trong Windows; tên đăng nhập và mật khẩu đi qua stdin, không nằm trên dòng lệnh
function Invoke-Ftp([string[]]$Lines) {
    $config = @("user = $(ConvertTo-CurlValue "${TaiKhoan}:$hostPass")", 'ssl-reqd', 'connect-timeout = 30', 'retry = 3', 'silent', 'show-error') + $Lines
    $old = $ErrorActionPreference; $ErrorActionPreference = 'Continue'
    try { $out = ($config -join "`n") | & "$env:SystemRoot\System32\curl.exe" --config - } finally { $ErrorActionPreference = $old }
    $script:FtpCode = $LASTEXITCODE
    return $out
}

function Send-Files([Collections.IDictionary]$Files) {
    $lines = @('ftp-create-dirs')
    foreach ($remote in $Files.Keys) {
        $lines += "upload-file = $(ConvertTo-CurlValue $Files[$remote].Replace('\', '/'))"
        $lines += "url = `"ftp://$FtpHost/$remote`""
    }
    Invoke-Ftp $lines | Out-Null
    if ($FtpCode -ne 0) { Stop-Deploy "Tải tệp lên InfinityFree bị lỗi (curl $FtpCode). Hãy chạy lại script." }
}

function Get-MailEnv([string]$Address) {
    return [ordered]@{ MAIL_MAILER = 'smtp'; MAIL_HOST = 'smtp.gmail.com'; MAIL_PORT = '587'; MAIL_USERNAME = $Address; MAIL_FROM_ADDRESS = $Address }
}

# Thay các dòng cùng tên trong nội dung .env, giữ nguyên các dòng khác
function Merge-Env([string[]]$Lines, [Collections.IDictionary]$Values) {
    $names = @($Values.Keys)
    $kept = @($Lines | Where-Object { $_ -and $names -notcontains $_.Split('=')[0] })
    return (($kept + @($names | ForEach-Object { "$_=$(ConvertTo-EnvValue $Values[$_])" })) -join "`n") + "`n"
}

# Hỏi App Password rồi thử đăng nhập Gmail ngay, để không đưa mật khẩu sai lên hosting
function Read-AppPassword([string]$Address) {
    $pass = (Read-Secret "App Password 16 ký tự của $Address (tạo tại https://myaccount.google.com/apppasswords)") -replace '\s', ''
    if ($pass.Length -ne 16) { Stop-Deploy 'App Password phải có đúng 16 ký tự, khác với mật khẩu Gmail.' }
    $config = @("user = $(ConvertTo-CurlValue "${Address}:$pass")", 'url = "smtp://smtp.gmail.com:587"', 'ssl-reqd', 'silent', 'connect-timeout = 20', 'max-time = 40', 'output = NUL')
    $old = $ErrorActionPreference; $ErrorActionPreference = 'Continue'
    try { ($config -join "`n") | & "$env:SystemRoot\System32\curl.exe" --config - } finally { $ErrorActionPreference = $old }
    if ($LASTEXITCODE -eq 67) { Stop-Deploy "Gmail không nhận App Password này cho $Address." }
    if ($LASTEXITCODE -in 6, 7, 28, 35) { Write-Host 'Máy này không nối được Gmail để thử trước, website sẽ thử lại.' -ForegroundColor Yellow }
    else { Write-Host "Gmail đã nhận App Password của $Address" -ForegroundColor Green }
    return $pass
}

# Trình cài đặt chạy một lần, chỉ mở được bằng khóa ngẫu nhiên
function New-Installer([string]$Path) {
    $key = (New-Key 24) -replace '[^A-Za-z0-9]', ''
    $hash = -join ([Security.Cryptography.SHA256]::Create().ComputeHash($OutputEncoding.GetBytes($key)) | ForEach-Object { $_.ToString('x2') })
    [IO.File]::WriteAllText($Path, [IO.File]::ReadAllText("$Mau\cai-dat.php").Replace('{{KHOA}}', $hash), $OutputEncoding)
    return $key
}

# Hosting chỉ cho trình duyệt thật vào trang nên bước cài đặt chạy trong trình duyệt
function Open-Installer([string]$WebUrl, [string]$Key) {
    $install = "$WebUrl/cai-dat.php?khoa=$Key"
    Start-Process $install
    Write-Host "Trình duyệt đang mở trang cài đặt, đợi tới khi hiện `"Đã cài xong`". Nếu không tự mở, dán địa chỉ này:"
    Write-Host $install
}

Show-Step '1/6 Kiểm tra công cụ'
$Php = "$Tools\php\php.exe"; $PhpIni = "$Tools\php\php.ini"
if (-not (Test-Path $Php)) { Stop-Deploy 'Chưa có PHP trong .cong-cu. Hãy chạy mo-app.bat một lần trước.' }
if (-not (Get-Command node -ErrorAction SilentlyContinue)) { Stop-Deploy 'Chưa có Node.js, hãy cài bản LTS tại https://nodejs.org rồi chạy lại.' }
if (-not (Get-Command vercel.cmd -ErrorAction SilentlyContinue)) {
    Write-Host 'Chưa có Vercel CLI, đang cài (npm install -g vercel)...'
    Invoke-Tool $PSScriptRoot 'npm.cmd' @('install', '-g', 'vercel')
    if (-not (Get-Command vercel.cmd -ErrorAction SilentlyContinue)) { Stop-Deploy 'Không cài được Vercel CLI.' }
}
Write-Host 'Nếu chưa đăng nhập, Vercel sẽ mở trình duyệt: đăng nhập rồi quay lại cửa sổ này.'
Invoke-Tool $PSScriptRoot 'vercel.cmd' @('whoami')
if ($LASTEXITCODE -ne 0) {
    Invoke-Tool $PSScriptRoot 'vercel.cmd' @('login')
    if ($LASTEXITCODE -ne 0) { Stop-Deploy 'Chưa đăng nhập được Vercel.' }
}

Show-Step '2/6 Nhập thông tin (mật khẩu và key không hiện khi gõ hoặc dán)'
if (-not $TenMien) { $TenMien = Read-Host 'Tên miền trên InfinityFree (ví dụ trolyhoctap.page.gd)' }
$TenMien = ($TenMien.Trim() -replace '^https?://', '').TrimEnd('/').ToLower()
if ($TenMien -notmatch '^[a-z0-9.-]+\.[a-z]{2,}$') { Stop-Deploy 'Tên miền không hợp lệ.' }
if (-not $TaiKhoan) { $TaiKhoan = Read-Host 'Username của hosting account (dạng if0_12345678)' }
$TaiKhoan = $TaiKhoan.Trim()
if ($TaiKhoan -notmatch '^[a-z]+\d*_\d+$') { Stop-Deploy 'Username phải có dạng if0_12345678.' }
$hostPass = Read-Secret 'Password của hosting account (không phải mật khẩu đăng nhập trang InfinityFree)'
$dirs = @(Invoke-Ftp @('list-only', "url = `"ftp://$FtpHost/`""))
if ($FtpCode -eq 67) { Stop-Deploy 'InfinityFree không nhận username hoặc password này.' }
if ($FtpCode -ne 0) { Stop-Deploy "Không nối được FTP của InfinityFree (curl $FtpCode)." }
$remote = if ($dirs -contains $TenMien) { "$TenMien/htdocs" } else { 'htdocs' }
Write-Host "Đã đăng nhập FTP, sẽ tải lên thư mục $remote" -ForegroundColor Green

if ($DoiGmail -or $ThemMau) {
    $values = [ordered]@{}
    $files = [ordered]@{ "$remote/routes/console.php" = "$WebDir\routes\console.php"; "$remote/database/seeders/DemoAccountsSeeder.php" = "$WebDir\database\seeders\DemoAccountsSeeder.php" }
    if ($DoiGmail) {
        $DoiGmail = $DoiGmail.Trim()
        if ($DoiGmail -notmatch '^[^@\s]+@[^@\s]+\.[^@\s]+$') { Stop-Deploy 'Email không hợp lệ.' }
        $gmailPass = Read-AppPassword $DoiGmail
        $values = Get-MailEnv $DoiGmail
        $values.MAIL_PASSWORD = $gmailPass
        $values.MAIL_THU = $DoiGmail
    }
    if ($ThemMau) {
        $demoPass = Read-Secret 'Mật khẩu chung cho 3 giảng viên và 7 sinh viên mẫu (ít nhất 8 ký tự)'
        if ($demoPass.Length -lt 8) { Stop-Deploy 'Mật khẩu phải có ít nhất 8 ký tự.' }
        if ($demoPass -cne (Read-Secret 'Nhập lại mật khẩu chung')) { Stop-Deploy 'Hai lần nhập mật khẩu không giống nhau.' }
        $values.DEMO_PASSWORD = $demoPass
    }
    Show-Step 'Cập nhật cấu hình trên hosting'
    $tmp = Join-Path ([IO.Path]::GetTempPath()) "tlht-$([guid]::NewGuid().ToString('N'))"
    New-Item -ItemType Directory $tmp | Out-Null
    try {
        Invoke-Ftp @("url = `"ftp://$FtpHost/$remote/.env`"", "output = $(ConvertTo-CurlValue "$tmp\env".Replace('\', '/'))") | Out-Null
        if ($FtpCode -ne 0) { Stop-Deploy "Không đọc được cấu hình trên hosting (curl $FtpCode). Web đã được cài chưa?" }
        $lines = [IO.File]::ReadAllLines("$tmp\env")
        $webUrl = ($lines | Where-Object { $_ -match '^APP_URL=' } | Select-Object -First 1) -replace '^APP_URL="?([^"]*)"?$', '$1'
        [IO.File]::WriteAllText("$tmp\env", (Merge-Env $lines $values), $OutputEncoding)
        $key = New-Installer "$tmp\cai-dat.php"
        $files["$remote/.env"] = "$tmp\env"
        $files["$remote/public/cai-dat.php"] = "$tmp\cai-dat.php"
        foreach ($name in $files.Keys) { Send-Files ([ordered]@{ $name = $files[$name] }) }
    }
    finally { Remove-Item $tmp -Recurse -Force -ErrorAction SilentlyContinue }
    Open-Installer $webUrl $key
    exit 0
}

# Chỉ cần bắt tay TLS xong với chứng chỉ hợp lệ; InfinityFree cắt mọi yêu cầu không đến từ trình duyệt nên không đọc được trang
$old = $ErrorActionPreference; $ErrorActionPreference = 'Continue'
$tls = & "$env:SystemRoot\System32\curl.exe" --silent --max-time 30 --output NUL --write-out '%{time_appconnect}' "https://$TenMien/"
$https = ($LASTEXITCODE -notin 35, 51, 60) -and ([double]::Parse($tls, [Globalization.CultureInfo]::InvariantCulture) -gt 0)
$ErrorActionPreference = $old
if (-not $https) {
    Write-Host "Tên miền chưa có chứng chỉ SSL hợp lệ: mật khẩu của người dùng sẽ đi qua mạng không mã hóa." -ForegroundColor Yellow
    if ((Read-Host 'Vẫn tiếp tục với http? (c/K)') -notmatch '^[cCyY]') { Stop-Deploy 'Tên miền con miễn phí của InfinityFree có sẵn SSL, có thể phải đợi vài giờ sau khi tạo. Tên miền riêng thì tạo ở mục Free SSL Certificates.' }
}
$webUrl = "$(if ($https) { 'https' } else { 'http' })://$TenMien"

if (-not $ChiCapNhat) {
    if (-not $DbHost) { $DbHost = (Read-Host 'MySQL Hostname (dạng sql123.infinityfree.com)').Trim() }
    if ($DbHost -notmatch '^[a-z0-9.-]+\.[a-z]+$') { Stop-Deploy 'MySQL Hostname không hợp lệ.' }
    if (-not $DbName) { $DbName = (Read-Host "Tên cơ sở dữ liệu (dạng ${TaiKhoan}_tlht)").Trim() }
    if ($DbName -notlike "${TaiKhoan}_*") { Stop-Deploy "Tên cơ sở dữ liệu phải bắt đầu bằng ${TaiKhoan}_" }
    $gemini = Read-Secret 'Gemini API key'
    if ($gemini.Length -lt 20) { Stop-Deploy 'Gemini API key quá ngắn.' }
    $adminEmail = (Read-Host 'Email đăng nhập của quản trị viên').Trim()
    if ($adminEmail -notmatch '^[^@\s]+@[^@\s]+\.[^@\s]+$') { Stop-Deploy 'Email không hợp lệ.' }
    $adminPass = Read-Secret 'Mật khẩu quản trị viên (ít nhất 8 ký tự)'
    if ($adminPass.Length -lt 8) { Stop-Deploy 'Mật khẩu phải có ít nhất 8 ký tự.' }
    if ($adminPass -cne (Read-Secret 'Nhập lại mật khẩu quản trị viên')) { Stop-Deploy 'Hai lần nhập mật khẩu không giống nhau.' }
    $demoPass = Read-Secret 'Mật khẩu chung cho 3 giảng viên và 7 sinh viên mẫu (Enter để bỏ qua)'
    if ($demoPass -and $demoPass.Length -lt 8) { Stop-Deploy 'Mật khẩu phải có ít nhất 8 ký tự.' }
    $gmail = (Read-Host 'Gmail dùng để gửi thư xác minh (Enter để bỏ qua)').Trim()
    $gmailPass = if ($gmail) { Read-AppPassword $gmail } else { '' }
    $internalKey = (New-Key 32) -replace '[^A-Za-z0-9]', ''
}

Show-Step "3/6 Deploy AI Service lên Vercel ($TenAI)"
Invoke-Tool $AiDir 'vercel.cmd' @('link', '--yes', '--project', $TenAI)
if ($LASTEXITCODE -ne 0) { Stop-Deploy 'Không tạo được project AI Service.' }
if (-not $ChiCapNhat) {
    Set-VercelEnv $AiDir ([ordered]@{
        INTERNAL_KEY = $internalKey; GEMINI_API_KEY = $gemini; VECTOR_STORE = 'none'; EMBED_MODEL = 'gemini-embedding-001'; RERANK_ENABLED = 'false'
    })
}
$aiUrls = Publish-Project $AiDir
$aiUrl = $aiUrls[0]
if (-not $ChiCapNhat) {
    $aiUrl = Find-LiveUrl $aiUrls '/health' '"vector_store":\s*"none"' @{ 'X-Internal-Key' = $internalKey }
    if (-not $aiUrl) { Stop-Deploy "AI Service đã deploy nhưng chưa trả lời đúng: $LastError" }
}
Write-Host "AI Service: $aiUrl" -ForegroundColor Green

Show-Step '4/6 Đóng gói website'
if (-not (Test-Path (Join-Path $WebDir 'node_modules'))) { Invoke-Tool $WebDir 'npm.cmd' @('ci') }
Invoke-Tool $WebDir 'npm.cmd' @('run', 'build')
if ($LASTEXITCODE -ne 0) { Stop-Deploy 'npm run build bị lỗi.' }
# Thư viện bản chạy thật (không có công cụ phát triển), chỉ cài lại khi composer.lock đổi
New-Item -ItemType Directory -Force "$Goi\zip" | Out-Null
$lock = (Get-FileHash "$WebDir\composer.lock").Hash
$mark = "$Goi\da-cai.txt"
if (-not (Test-Path $mark) -or (Get-Content $mark) -ne $lock) {
    Write-Host 'Đang cài thư viện PHP bản chạy thật, mất khoảng 2 phút...'
    if (-not (Test-Path "$Tools\composer.phar")) {
        Invoke-WebRequest 'https://github.com/composer/composer/releases/latest/download/composer.phar' -OutFile "$Tools\composer.phar" -UseBasicParsing
    }
    Copy-Item "$WebDir\composer.json", "$WebDir\composer.lock" $Goi -Force
    Invoke-Tool $Goi $Php @('-c', $PhpIni, "$Tools\composer.phar", 'install', '--no-dev', '--no-scripts', '--no-interaction', '--no-progress')
    if ($LASTEXITCODE -ne 0) { Stop-Deploy 'composer install bị lỗi.' }
    [IO.File]::WriteAllText($mark, $lock)
}
# Chỉ sửa mã thì không gửi lại thư viện đã có trên hosting (chiếm gần hết thời gian đóng gói và tải lên)
$daTai = "$Goi\da-tai.txt"
$vendor = if ($ChiCapNhat -and (Test-Path $daTai) -and (Get-Content $daTai) -eq "$TenMien $lock") { '-' } else { "$Goi\vendor" }
Invoke-Tool $Mau $Php @('-c', $PhpIni, 'dong-goi.php', $WebDir, $vendor, "$Goi\zip")
if ($LASTEXITCODE -ne 0) { Stop-Deploy 'Đóng gói bị lỗi.' }

Show-Step "5/6 Tải lên InfinityFree"
$utf8 = New-Object Text.UTF8Encoding $false
$tmp = Join-Path ([IO.Path]::GetTempPath()) "tlht-$([guid]::NewGuid().ToString('N'))"
New-Item -ItemType Directory $tmp | Out-Null
try {
    $ht = [IO.File]::ReadAllText("$Mau\htaccess.txt").Replace('#HTTPS#', $(if ($https) { '' } else { '# ' }))
    [IO.File]::WriteAllText("$tmp\htaccess", $ht, $utf8)
    $key = New-Installer "$tmp\cai-dat.php"
    $files = [ordered]@{ "$remote/.htaccess" = "$tmp\htaccess"; "$remote/public/.htaccess" = "$WebDir\public\.htaccess" }
    if (-not $ChiCapNhat) {
        $webEnv = [ordered]@{
            APP_NAME = 'Trợ lý học tập ảo'; APP_ENV = 'production'; APP_DEBUG = 'false'; APP_KEY = "base64:$(New-Key 32)"
            APP_LOCALE = 'vi'; APP_URL = $webUrl; LOG_CHANNEL = 'single'; LOG_LEVEL = 'warning'
            DB_CONNECTION = 'mysql'; DB_HOST = $DbHost; DB_DATABASE = $DbName; DB_USERNAME = $TaiKhoan; DB_PASSWORD = $hostPass
            SESSION_DRIVER = 'database'; SESSION_SECURE_COOKIE = "$https".ToLower(); CACHE_STORE = 'database'; QUEUE_CONNECTION = 'sync'
            AI_SERVICE_URL = $aiUrl; AI_INTERNAL_KEY = $internalKey; CHUNK_STORE = 'website'; DOCUMENT_STORAGE = 'disk'; MAX_UPLOAD_MB = '4'
            ADMIN_EMAIL = $adminEmail; ADMIN_PASSWORD = $adminPass; MAIL_MAILER = 'log'
        }
        if ($demoPass) { $webEnv.DEMO_PASSWORD = $demoPass }
        if ($gmail) {
            $mail = Get-MailEnv $gmail
            foreach ($name in $mail.Keys) { $webEnv[$name] = $mail[$name] }
            $webEnv.MAIL_PASSWORD = $gmailPass
        }
        [IO.File]::WriteAllText("$tmp\env", (($webEnv.Keys | ForEach-Object { "$_=$(ConvertTo-EnvValue $webEnv[$_])" }) -join "`n") + "`n", $utf8)
        $files["$remote/.env"] = "$tmp\env"
    }
    # .htaccess lên trước để .env không lúc nào đọc được từ ngoài
    foreach ($name in $files.Keys) { Send-Files ([ordered]@{ $name = $files[$name] }) }
    foreach ($zip in Get-ChildItem "$Goi\zip\*.zip") {
        Write-Host "   $($zip.Name)"
        Send-Files ([ordered]@{ "$remote/goi-cai-dat/$($zip.Name)" = $zip.FullName })
    }
    Send-Files ([ordered]@{ "$remote/public/cai-dat.php" = "$tmp\cai-dat.php" })
    [IO.File]::WriteAllText($daTai, "$TenMien $lock")
}
finally { Remove-Item $tmp -Recurse -Force -ErrorAction SilentlyContinue }

Show-Step '6/6 Cài đặt trên hosting'
Open-Installer $webUrl $key
Write-Host "`nSau đó mở website: $webUrl/login" -ForegroundColor Green
if (-not $ChiCapNhat) {
    Write-Host "Đăng nhập quản trị viên bằng: $adminEmail"
    if ($demoPass) { Write-Host 'Tài khoản mẫu: gv.csdl, gv.mmt, gv.oop và sv22004002 đến sv22004008 (đuôi @tlht.test, mật khẩu mẫu vừa nhập)' }
}
