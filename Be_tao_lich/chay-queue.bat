@echo off
REM Chay "nguoi gui email" (queue worker). Phai de cua so nay mo thi email moi duoc gui di.
REM Tu dong khoi dong lai sau moi 1 gio hoac khi bi loi.
cd /d "%~dp0"
:loop
C:\php83\php.exe artisan queue:work --tries=3 --sleep=3 --timeout=90 --max-time=3600
timeout /t 3 >nul
goto loop
