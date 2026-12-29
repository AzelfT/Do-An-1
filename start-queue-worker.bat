@echo off
REM Chay Laravel Queue Worker de xu ly job nap tai lieu.
REM Tu bat Redis cua Laragon neu Redis chua chay.
tasklist /FI "IMAGENAME eq redis-server.exe" | find /I "redis-server.exe" >nul
if errorlevel 1 (
    echo Dang bat Redis...
    start "Redis" /MIN /D "C:\laragon\bin\redis\redis-x64-5.0.14.1" redis-server.exe --port 6379
    timeout /t 2 >nul
)
REM Tu bat Mailpit (hop thu thu nghiem: http://127.0.0.1:8025) de nhan email dat lai mat khau.
tasklist /FI "IMAGENAME eq mailpit.exe" | find /I "mailpit.exe" >nul
if errorlevel 1 (
    echo Dang bat Mailpit...
    start "Mailpit" /MIN /D "C:\laragon\bin\mailpit\1.22.3" mailpit.exe
)
cd /d "%~dp0tro-ly-hoc-tap"
C:\laragon\bin\php\php-8.3.16-Win32-vs16-x64\php.exe artisan queue:work --timeout=900 --tries=1
