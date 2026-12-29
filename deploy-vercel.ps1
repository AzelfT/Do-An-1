<#
  Đưa Trợ lý học tập ảo lên Vercel (2 project: AI Service và website).

  Lần đầu:                powershell -ExecutionPolicy Bypass -File .\deploy-vercel.ps1
  Sau khi chỉ sửa mã:     powershell -ExecutionPolicy Bypass -File .\deploy-vercel.ps1 -ChiCapNhat

  Script hỏi: Service URI của MySQL (Aiven), Gemini API key, email và mật khẩu quản trị viên, Gmail gửi thư (không bắt buộc).
  Các giá trị này được gửi thẳng vào phần Environment Variables của Vercel, không ghi vào thư mục dự án.
#>
param(
    [string]$TenWeb = 'tro-ly-hoc-tap',
    [string]$TenAI = 'tro-ly-hoc-tap-ai',
    [switch]$ChiCapNhat
)

$ErrorActionPreference = 'Stop'
$WebDir = Join-Path $PSScriptRoot 'tro-ly-hoc-tap'
$AiDir = Join-Path $PSScriptRoot 'ai-service'
[Net.ServicePointManager]::SecurityProtocol = [Net.SecurityProtocolType]::Tls12
[Console]::OutputEncoding = [Text.Encoding]::UTF8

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

Show-Step '1/6 Kiểm tra công cụ'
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

if (-not $ChiCapNhat) {
    Show-Step '2/6 Nhập thông tin (mật khẩu và key không hiện khi gõ hoặc dán)'
    $dbUrl = Read-Secret 'Service URI của MySQL trên Aiven (mysql://...)'
    if ($dbUrl -notmatch '^mysql://[^:/@]+:[^@]+@[^:/@]+:\d+/[^?]+') { Stop-Deploy 'Service URI phải có dạng mysql://tên:mật_khẩu@máy_chủ:cổng/tên_csdl' }
    $gemini = Read-Secret 'Gemini API key'
    if ($gemini.Length -lt 20) { Stop-Deploy 'Gemini API key quá ngắn.' }
    $adminEmail = (Read-Host 'Email đăng nhập của quản trị viên').Trim()
    if ($adminEmail -notmatch '^[^@\s]+@[^@\s]+\.[^@\s]+$') { Stop-Deploy 'Email không hợp lệ.' }
    $adminPass = Read-Secret 'Mật khẩu quản trị viên (ít nhất 8 ký tự)'
    if ($adminPass.Length -lt 8) { Stop-Deploy 'Mật khẩu phải có ít nhất 8 ký tự.' }
    if ($adminPass -cne (Read-Secret 'Nhập lại mật khẩu quản trị viên')) { Stop-Deploy 'Hai lần nhập mật khẩu không giống nhau.' }
    $demoPass = Read-Secret 'Mật khẩu cho tài khoản mẫu giảng viên/sinh viên (Enter để bỏ qua)'
    if ($demoPass -and $demoPass.Length -lt 8) { Stop-Deploy 'Mật khẩu phải có ít nhất 8 ký tự.' }
    $gmail = (Read-Host 'Gmail dùng để gửi thư xác minh (Enter để bỏ qua)').Trim()
    $gmailPass = ''
    if ($gmail) { $gmailPass = (Read-Secret 'App Password 16 ký tự của Gmail đó') -replace '\s', '' }

    $internalKey = (New-Key 32) -replace '[^A-Za-z0-9]', ''
    $aiEnv = [ordered]@{
        INTERNAL_KEY = $internalKey; GEMINI_API_KEY = $gemini; DATABASE_URL = $dbUrl; DB_SSL = 'true'
        VECTOR_STORE = 'mysql'; EMBED_MODEL = 'gemini-embedding-001'; RERANK_ENABLED = 'false'
    }
    $webEnv = [ordered]@{
        APP_NAME = 'Trợ lý học tập ảo'; APP_ENV = 'production'; APP_DEBUG = 'false'; APP_KEY = "base64:$(New-Key 32)"
        APP_LOCALE = 'vi'; APP_URL = "https://$TenWeb.vercel.app"; TRUSTED_PROXIES = '*'
        LOG_CHANNEL = 'stderr'; DB_CONNECTION = 'mysql'; DB_URL = $dbUrl; DB_SSL = 'true'
        SESSION_DRIVER = 'database'; SESSION_SECURE_COOKIE = 'true'; CACHE_STORE = 'database'; QUEUE_CONNECTION = 'sync'
        DOCUMENT_STORAGE = 'database'; MAX_UPLOAD_MB = '4'; PHP_CLI_SERVER_WORKERS = '4'
        AI_INTERNAL_KEY = $internalKey; ADMIN_EMAIL = $adminEmail; ADMIN_PASSWORD = $adminPass; MAIL_MAILER = 'log'
    }
    if ($demoPass) { $webEnv.DEMO_PASSWORD = $demoPass }
    if ($gmail) {
        $webEnv.MAIL_MAILER = 'smtp'; $webEnv.MAIL_HOST = 'smtp.gmail.com'; $webEnv.MAIL_PORT = '587'
        $webEnv.MAIL_USERNAME = $gmail; $webEnv.MAIL_PASSWORD = $gmailPass; $webEnv.MAIL_FROM_ADDRESS = $gmail
    }
}

Show-Step '3/6 Đóng gói giao diện'
if (-not (Test-Path (Join-Path $WebDir 'node_modules'))) { Invoke-Tool $WebDir 'npm.cmd' @('ci') }
Invoke-Tool $WebDir 'npm.cmd' @('run', 'build')
if ($LASTEXITCODE -ne 0) { Stop-Deploy 'npm run build bị lỗi.' }

Show-Step "4/6 Deploy AI Service ($TenAI)"
Invoke-Tool $AiDir 'vercel.cmd' @('link', '--yes', '--project', $TenAI)
if ($LASTEXITCODE -ne 0) { Stop-Deploy 'Không tạo được project AI Service.' }
if (-not $ChiCapNhat) { Set-VercelEnv $AiDir $aiEnv }
$aiUrls = Publish-Project $AiDir
if ($ChiCapNhat) { $aiUrl = $aiUrls[0] }
else {
    $aiUrl = Find-LiveUrl $aiUrls '/health' '"vector_store":\s*"mysql"' @{ 'X-Internal-Key' = $internalKey }
    if (-not $aiUrl) { Stop-Deploy "AI Service đã deploy nhưng chưa trả lời đúng: $LastError" }
}
Write-Host "AI Service: $aiUrl" -ForegroundColor Green

Show-Step "5/6 Deploy website ($TenWeb): tạo bảng, tạo quản trị viên"
Invoke-Tool $WebDir 'vercel.cmd' @('link', '--yes', '--project', $TenWeb)
if ($LASTEXITCODE -ne 0) { Stop-Deploy 'Không tạo được project website.' }
if (-not $ChiCapNhat) { $webEnv.AI_SERVICE_URL = $aiUrl; Set-VercelEnv $WebDir $webEnv }
$webUrls = Publish-Project $WebDir

Show-Step '6/6 Kiểm tra trang đã lên mạng'
$webUrl = Find-LiveUrl $webUrls '/login' 'name="password"'
if (-not $webUrl) { Stop-Deploy "Website đã deploy nhưng chưa mở được: $LastError. Xem nhật ký: vercel logs $($webUrls[0])" }
if (-not $ChiCapNhat) {
    # Tài khoản đã nằm trong CSDL (mật khẩu đã băm) nên không cần giữ mật khẩu ở biến môi trường nữa
    foreach ($name in @('ADMIN_PASSWORD', 'DEMO_PASSWORD')) {
        if ($webEnv.Contains($name)) {
            Push-Location $WebDir
            cmd /c "vercel.cmd env rm $name production --yes > nul 2>&1"
            if ($LASTEXITCODE -ne 0) { Write-Host "Hãy tự xóa biến $name trong Settings > Environment Variables trên Vercel." -ForegroundColor Yellow }
            Pop-Location
        }
    }
}
Write-Host "`nXONG. Mở website: $webUrl" -ForegroundColor Green
if (-not $ChiCapNhat) {
    Write-Host "Đăng nhập quản trị viên bằng: $adminEmail"
    if ($demoPass) { Write-Host 'Tài khoản mẫu: giangvien@tlht.test và sinhvien@tlht.test (mật khẩu mẫu vừa nhập)' }
}
