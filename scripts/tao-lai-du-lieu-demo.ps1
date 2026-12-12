# Sinh lai du lieu demo voi "hom nay" tuy chon (Thu 2 - Thu 5), dung cho cac buoi tap truoc ngay bao ve.
#   powershell -ExecutionPolicy Bypass -File scripts\tao-lai-du-lieu-demo.ps1 -Ngay 2026-12-07
# Mat khoang 6-7 phut. Chi ghi database smart_scheduling_demo.
# Ngay 2026-12-17 ghi vao database\demo\sql (ban chinh thuc); ngay khac ghi vao database\demo\sql_tap.
param([string]$Ngay = '2026-12-17')
$ErrorActionPreference = 'Stop'
$goc = Split-Path -Parent $PSScriptRoot
$be = Join-Path $goc 'Be_tao_lich'

$env:APP_CONFIG_CACHE = 'bootstrap/cache/demo-config.php'
$env:APP_ROUTES_CACHE = 'bootstrap/cache/demo-routes.php'
$env:DB_DATABASE = 'smart_scheduling_demo'
$env:MAIL_MAILER = 'array'
$env:QUEUE_CONNECTION = 'database'
$env:CACHE_STORE = 'array'
$env:LOG_CHANNEL = 'null'
$env:AI_SERVICE_URL = 'http://127.0.0.1:9'     # khong goi AI khi sinh du lieu
$env:GEMINI_API_KEY = 'tat'
$env:PYTHON_PATH = Join-Path $goc 'scheduling-service\venv\Scripts\python.exe'

Push-Location $be
try {
    & 'C:\php83\php.exe' database\demo\tao_du_lieu_demo.php "--ngay=$Ngay"
} finally { Pop-Location }
