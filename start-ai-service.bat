@echo off
REM Chay AI Service (Python FastAPI) o cong 8001, chi nghe noi bo 127.0.0.1
cd /d "%~dp0ai-service"
if not exist .venv\Scripts\activate.bat (
    echo Chua cai moi truong Python. Lam theo HUONG_DAN_CHAY.md, hoac dung mo-app.bat.
    pause
    exit /b 1
)
call .venv\Scripts\activate.bat
uvicorn app.main:app --host 127.0.0.1 --port 8001
