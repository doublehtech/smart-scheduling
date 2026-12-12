@echo off
REM Chay backend Laravel voi nhieu tien trinh PHP (nhanh hon "php artisan serve", AI khong lam treo ca web).
REM Mac dinh: cong 8000, 6 tien trinh. Doi bang: set PORT=8000 / set WORKERS=8 truoc khi chay.
cd /d "%~dp0"
node serve-multi.mjs
pause
