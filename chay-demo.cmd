@echo off
REM Bat toan bo he thong Smart Scheduling de demo. Moi dich vu mot cua so, dong cua so la tat dich vu.
REM   chay-demo.cmd              bat ca hang doi (queue). Neu .env dang MAIL_MAILER=smtp thi GUI EMAIL THAT
REM   chay-demo.cmd khong-queue  khong bat hang doi, email nam cho trong bang jobs
REM Dang dung database demo (scripts\chuyen-db.ps1 demo) thi MAIL_MAILER=log: khong co email that.
REM Yeu cau: MySQL dang chay.
setlocal
set "ROOT=%~dp0"

netstat -ano | findstr /r /c:":3306 .*LISTENING" >nul || (echo [LOI] MySQL chua chay ^(cong 3306^). Bat MySQL roi chay lai. & pause & exit /b 1)

call :mo 8000 "SS Backend 8000"    "Be_tao_lich"        "node serve-multi.mjs"
call :mo 8010 "SS Xep lich 8010"   "scheduling-service" "venv\Scripts\python.exe main.py"
call :mo 8003 "SS Tro ly AI 8003"  "ai-service"         "python -m app.main"
call :mo 5173 "SS Giao dien 5173"  "smart-scheduling"   "npm run dev -- --strictPort"
if /i not "%~1"=="khong-queue" call :queue

echo Cho cac dich vu khoi dong...
ping -n 9 127.0.0.1 >nul
start "" http://localhost:5173
echo.
echo Web:      http://localhost:5173
echo Backend:  http://127.0.0.1:8000
echo Xep lich: http://127.0.0.1:8010/docs
echo AI:       http://127.0.0.1:8003/health
pause
exit /b 0

:queue
powershell -NoProfile -Command "if (Get-CimInstance Win32_Process -Filter \"Name='php.exe'\" | Where-Object CommandLine -match 'queue:work') { exit 1 }"
if errorlevel 1 (echo [BO QUA] Queue dang chay san, khong mo them & exit /b 0)
findstr /b /c:"MAIL_MAILER=smtp" "%ROOT%Be_tao_lich\.env" >nul && echo [CHU Y] MAIL_MAILER=smtp: queue se GUI EMAIL THAT, ke ca thu dang cho tu truoc
start "SS Queue" /d "%ROOT%Be_tao_lich" cmd /c .\chay-queue.bat
echo [BAT] Queue
exit /b 0

:mo
netstat -ano | findstr /r /c:":%1 .*LISTENING" >nul && (echo [BO QUA] Cong %1 dang duoc dung, khong mo them %2 & exit /b 0)
start %2 /d "%ROOT%%~3" cmd /k %~4
echo [BAT] %~2
exit /b 0
