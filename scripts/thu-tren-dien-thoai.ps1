# Mở hệ thống cho điện thoại qua đường hầm HTTPS (cloudflared) để thử GPS / camera chấm công.
# Cần: Backend đang chạy ở cổng 8000 (C:\php83\php.exe artisan serve --port=8000).
# Cách dùng (PowerShell, tại thư mục gốc dự án):  .\scripts\thu-tren-dien-thoai.ps1
# Dừng: đóng các cửa sổ vừa mở hoặc Ctrl+C. Xong việc nhớ tắt vì link tạm thời này truy cập được từ Internet.

$ErrorActionPreference = 'Stop'
$root = Split-Path -Parent $PSScriptRoot
$fe = Join-Path $root 'smart-scheduling'
$cf = (Get-Command cloudflared -ErrorAction SilentlyContinue).Source
if (-not $cf) { $cf = 'C:\Program Files (x86)\cloudflared\cloudflared.exe' }
if (-not (Test-Path $cf)) { throw 'Chưa cài cloudflared.' }

function Start-Tunnel($port, $name) {
  $log = Join-Path $env:TEMP "cf_$name.log"
  Remove-Item $log -ErrorAction SilentlyContinue
  Start-Process -FilePath $cf -ArgumentList "tunnel --url http://localhost:$port" -RedirectStandardError $log -WindowStyle Minimized | Out-Null
  for ($i = 0; $i -lt 40; $i++) {
    Start-Sleep -Milliseconds 750
    if (Test-Path $log) {
      $m = Select-String -Path $log -Pattern 'https://[a-z0-9-]+\.trycloudflare\.com' -ErrorAction SilentlyContinue | Select-Object -First 1
      if ($m) { return $m.Matches[0].Value }
    }
  }
  throw "Không lấy được link đường hầm cho cổng $port (xem $log)."
}

# Kiểm tra backend
try { Invoke-WebRequest -Uri 'http://localhost:8000/api' -UseBasicParsing -TimeoutSec 4 | Out-Null } catch {
  if (-not $_.Exception.Response) { throw 'Backend chưa chạy ở cổng 8000. Hãy chạy: C:\php83\php.exe artisan serve --port=8000' }
}

Write-Host '1/3 Mở đường hầm cho Backend (8000)...'
$api = Start-Tunnel 8000 'api'
# File .env.tunnel chỉ dùng cho chế độ dev:tunnel, KHÔNG ảnh hưởng .env thường
Set-Content -Path (Join-Path $fe '.env.tunnel') -Value "VITE_API_URL=$api/api" -Encoding ascii

Write-Host '2/3 Chạy giao diện chế độ tunnel (cổng 5175)...'
Start-Process -FilePath 'powershell' -ArgumentList '-NoExit', '-Command', "Set-Location '$fe'; npm run dev:tunnel"
Start-Sleep -Seconds 5

Write-Host '3/3 Mở đường hầm cho giao diện (5175)...'
$web = Start-Tunnel 5175 'web'

Write-Host ''
Write-Host "Mở link này trên điện thoại: $web" -ForegroundColor Green
Write-Host "(Backend qua: $api)"
Write-Host 'Vào trang Chấm công và cho phép quyền vị trí. Thử xong hãy đóng các cửa sổ cloudflared và npm.'
