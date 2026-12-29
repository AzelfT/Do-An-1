@echo off
REM Chay AI Service (Python FastAPI) o cong 8001, chi nghe noi bo 127.0.0.1
cd /d "%~dp0ai-service"
call .venv\Scripts\activate.bat
uvicorn app.main:app --host 127.0.0.1 --port 8001
