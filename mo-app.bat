@echo off
REM Bam dup de mo app tren may khong co Laragon. Lan dau can Internet de tai PHP va MySQL.
powershell -NoProfile -ExecutionPolicy Bypass -File "%~dp0mo-app.ps1" %*
if errorlevel 1 pause
