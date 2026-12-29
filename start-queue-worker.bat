@echo off
setlocal
REM Chay Laravel Queue Worker de xu ly job nap tai lieu.
REM Tim Laragon: bien LARAGON neu co, roi thu muc chua du an (laragon\www\...), roi o C va D
if not defined LARAGON for %%r in ("%~dp0..\.." "C:\laragon" "D:\laragon") do if not defined LARAGON if exist "%%~fr\bin\php" set "LARAGON=%%~fr"
if not defined LARAGON set "LARAGON=C:\laragon"
REM Tim PHP 8 cua Laragon, uu tien 8.3
set "PHP="
for /d %%d in ("%LARAGON%\bin\php\php-8*") do if exist "%%d\php.exe" set "PHP=%%d\php.exe"
for /d %%d in ("%LARAGON%\bin\php\php-8.3*") do if exist "%%d\php.exe" set "PHP=%%d\php.exe"
if not defined PHP (
    echo Khong tim thay PHP 8 trong %LARAGON%\bin\php. May khong co Laragon thi dung mo-app.bat.
    pause
    exit /b 1
)
REM Tu bat Redis cua Laragon neu Redis chua chay.
set "REDIS="
for /d %%d in ("%LARAGON%\bin\redis\*") do if exist "%%d\redis-server.exe" set "REDIS=%%d"
tasklist /FI "IMAGENAME eq redis-server.exe" | "%SystemRoot%\System32\find.exe" /I "redis-server.exe" >nul
if errorlevel 1 if defined REDIS (
    echo Dang bat Redis...
    start "Redis" /MIN /D "%REDIS%" redis-server.exe --port 6379
    timeout /t 2 >nul
)
REM Tu bat Mailpit (hop thu thu nghiem: http://127.0.0.1:8025) de nhan email dat lai mat khau.
set "MAILPIT="
for /d %%d in ("%LARAGON%\bin\mailpit\*") do if exist "%%d\mailpit.exe" set "MAILPIT=%%d"
tasklist /FI "IMAGENAME eq mailpit.exe" | "%SystemRoot%\System32\find.exe" /I "mailpit.exe" >nul
if errorlevel 1 if defined MAILPIT (
    echo Dang bat Mailpit...
    start "Mailpit" /MIN /D "%MAILPIT%" mailpit.exe
)
cd /d "%~dp0tro-ly-hoc-tap"
"%PHP%" artisan queue:work --timeout=900 --tries=1
