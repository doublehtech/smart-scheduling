@echo off
REM Bat ban Docker va dua web len Firebase bang mot lan bam.
REM   chay-web.cmd          -> https://smart-scheduling-57.web.app
REM Moi lan chay: mo duong ham moi, build va deploy lai (vai phut). Giu may bat de web hoat dong.
REM Tat link cong khai: taskkill /f /im cloudflared.exe
setlocal
set "ROOT=%~dp0"
set "PROJECT=smart-scheduling-57"
cd /d "%ROOT%"
REM Chi dung khi database Docker con trong (lan dau hoac da xoa volume)
if exist "%ROOT%database\DEMO_DAY_DU.sql" set "SEED_SQL=./database/DEMO_DAY_DU.sql"

echo [1/3] Kiem tra Docker...
docker info >nul 2>&1 && goto docker_ok
if not exist "%ProgramFiles%\Docker\Docker\Docker Desktop.exe" (echo [LOI] Khong tim thay Docker Desktop, hay mo bang tay roi chay lai. & goto loi)
echo       Dang mo Docker Desktop, cho toi da 3 phut...
start "" "%ProgramFiles%\Docker\Docker\Docker Desktop.exe"
set /a LAN=0
:cho_docker
ping -n 4 127.0.0.1 >nul
docker info >nul 2>&1 && goto docker_ok
set /a LAN+=1
if %LAN% lss 60 goto cho_docker
echo [LOI] Docker chua san sang.
goto loi

:docker_ok
echo [2/3] Bat cac container...
docker compose up -d
if errorlevel 1 (echo [LOI] docker compose that bai. & goto loi)
set /a LAN=0
:cho_web
curl -s -o nul -H "Accept: application/json" -w "%%{http_code}" http://localhost:8080/api/auth/me 2>nul | findstr /x "401" >nul && goto web_ok
set /a LAN+=1
if %LAN% geq 60 (echo [LOI] Backend o cong 8080 khong tra loi. Xem: docker compose logs backend & goto loi)
ping -n 4 127.0.0.1 >nul
goto cho_web

:web_ok
echo [3/3] Mo duong ham va deploy len Firebase...
set /a THU=1
:thu_deploy
powershell -NoProfile -ExecutionPolicy Bypass -File "%ROOT%scripts\dua-len-firebase.ps1" -Project %PROJECT%
if not errorlevel 1 goto deploy_ok
if %THU% geq 3 (echo [LOI] Deploy that bai 3 lan. Loi 429: Cloudflare tam gioi han, doi vai phut roi chay lai. Chua dang nhap: chay firebase login & goto loi)
set /a THU+=1
echo       Thu lai lan %THU% sau 60 giay...
ping -n 61 127.0.0.1 >nul
goto thu_deploy

:deploy_ok
REM Deploy xong moi tat cac duong ham cu (giu cai moi nhat), de loi giua chung khong lam mat web dang chay
powershell -NoProfile -Command "Get-CimInstance Win32_Process -Filter \"Name='cloudflared.exe'\" | Where-Object CommandLine -match 'localhost:8080' | Sort-Object CreationDate -Descending | Select-Object -Skip 1 | ForEach-Object { Stop-Process -Id $_.ProcessId -Force }"

echo.
echo XONG. Web: https://%PROJECT%.web.app  (tai lai bang Ctrl+F5)
echo Tren may: http://localhost:8080
start "" https://%PROJECT%.web.app
pause
exit /b 0

:loi
pause
exit /b 1
