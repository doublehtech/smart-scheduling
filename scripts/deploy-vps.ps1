# Deploy native trên VPS Windows (KHÔNG Docker) — cùng máy Klear nhưng process/PM2 riêng.
# Chạy trong thư mục repo, ví dụ: C:\smart-scheduling
#   powershell -ExecutionPolicy Bypass -File .\scripts\deploy-vps.ps1

$ErrorActionPreference = "Stop"

$Root = Resolve-Path (Join-Path $PSScriptRoot "..")
Set-Location $Root

function Read-DotEnv([string]$Path) {
  $map = @{}
  if (-not (Test-Path $Path)) { return $map }
  Get-Content $Path -Encoding UTF8 | ForEach-Object {
    $line = $_.Trim()
    if ($line -eq "" -or $line.StartsWith("#")) { return }
    $i = $line.IndexOf("=")
    if ($i -lt 1) { return }
    $k = $line.Substring(0, $i).Trim()
    $v = $line.Substring($i + 1).Trim()
    if (($v.StartsWith('"') -and $v.EndsWith('"')) -or ($v.StartsWith("'") -and $v.EndsWith("'"))) {
      $v = $v.Substring(1, $v.Length - 2)
    }
    $map[$k] = $v
  }
  return $map
}

function Assert-Cmd([string]$Name) {
  $c = Get-Command $Name -ErrorAction SilentlyContinue
  if (-not $c) { throw "Thiếu lệnh '$Name' trong PATH. Cài rồi mở lại shell / restart runner." }
  return $c.Source
}

Write-Host "==> Thư mục: $Root"
Write-Host "==> Chế độ: native Windows (PM2), không Docker"

if (-not (Test-Path (Join-Path $Root ".env"))) {
  throw "Thiếu $Root\.env — copy từ .env.example rồi điền WEB_PORT, APP_URL"
}
if (-not (Test-Path (Join-Path $Root "Be_tao_lich\.env"))) {
  throw "Thiếu Be_tao_lich\.env — copy từ Be_tao_lich\.env.example, điền DB_* / APP_KEY / FRONTEND_URL"
}

$rootEnv = Read-DotEnv (Join-Path $Root ".env")
$WEB_PORT = if ($rootEnv["WEB_PORT"]) { $rootEnv["WEB_PORT"] } else { "8088" }
$APP_URL = if ($rootEnv["APP_URL"]) { $rootEnv["APP_URL"] } else { "http://localhost:$WEB_PORT" }
$PHP = if ($rootEnv["PHP_BINARY"]) { $rootEnv["PHP_BINARY"] } else { "C:\php83\php.exe" }
if (-not (Test-Path $PHP)) {
  $phpCmd = Get-Command php -ErrorAction SilentlyContinue
  if ($phpCmd) { $PHP = $phpCmd.Source } else { throw "Không tìm thấy PHP ($PHP). Đặt PHP_BINARY trong .env" }
}

Assert-Cmd "node" | Out-Null
Assert-Cmd "npm" | Out-Null
Assert-Cmd "composer" | Out-Null
Assert-Cmd "pm2" | Out-Null

$env:PHP_BINARY = $PHP
$env:WEB_PORT = $WEB_PORT
$env:BACKEND_URL = "http://127.0.0.1:8000"

Write-Host "==> PHP: $PHP"
Write-Host "==> WEB_PORT: $WEB_PORT  APP_URL: $APP_URL"

# --- Backend ---
Write-Host "==> composer install (Be_tao_lich)"
Push-Location (Join-Path $Root "Be_tao_lich")
composer install --no-dev --optimize-autoloader --no-interaction
if ($LASTEXITCODE -ne 0) { throw "composer install failed" }

Write-Host "==> laravel migrate + cache"
& $PHP artisan migrate --force
if ($LASTEXITCODE -ne 0) { throw "artisan migrate failed" }
& $PHP artisan storage:link 2>$null
& $PHP artisan config:cache
& $PHP artisan route:cache
& $PHP artisan view:cache
Pop-Location

# --- Frontend build (VITE_API_URL=/api → cùng origin với gateway) ---
Write-Host "==> npm ci + build (smart-scheduling)"
Push-Location (Join-Path $Root "smart-scheduling")
if (-not (Test-Path "package-lock.json")) { throw "Thiếu smart-scheduling/package-lock.json" }
npm ci
if ($LASTEXITCODE -ne 0) { throw "npm ci failed" }
$env:VITE_API_URL = "/api"
npm run build
if ($LASTEXITCODE -ne 0) { throw "npm run build failed" }
if (-not (Test-Path "dist\index.html")) { throw "Build xong nhưng thiếu dist/index.html" }
Pop-Location

# --- Python venv (scheduling) ---
$schedDir = Join-Path $Root "scheduling-service"
$schedPy = Join-Path $schedDir "venv\Scripts\python.exe"
$schedReq = Join-Path $schedDir "requirements.txt"
if (-not (Test-Path $schedPy)) {
  Write-Host "==> Tạo venv scheduling-service"
  Assert-Cmd "python" | Out-Null
  Push-Location $schedDir
  python -m venv venv
  if ($LASTEXITCODE -ne 0) { throw "venv scheduling failed" }
  Pop-Location
}
if (Test-Path $schedReq) {
  Write-Host "==> pip install scheduling-service"
  & $schedPy -m pip install -r $schedReq
  if ($LASTEXITCODE -ne 0) { throw "pip scheduling failed" }
}

# --- Python venv (ai-service) ---
$aiDir = Join-Path $Root "ai-service"
$aiPy = Join-Path $aiDir ".venv\Scripts\python.exe"
$aiPyAlt = Join-Path $aiDir "venv\Scripts\python.exe"
$aiReq = Join-Path $aiDir "requirements.txt"
if (-not (Test-Path $aiPy) -and -not (Test-Path $aiPyAlt)) {
  Write-Host "==> Tạo venv ai-service (.venv)"
  Assert-Cmd "python" | Out-Null
  Push-Location $aiDir
  python -m venv .venv
  if ($LASTEXITCODE -ne 0) { throw "venv ai-service failed" }
  Pop-Location
  $aiPy = Join-Path $aiDir ".venv\Scripts\python.exe"
}
if (-not (Test-Path $aiPy)) { $aiPy = $aiPyAlt }
if ((Test-Path $aiReq) -and (Test-Path $aiPy)) {
  Write-Host "==> pip install ai-service"
  & $aiPy -m pip install -r $aiReq
  if ($LASTEXITCODE -ne 0) { throw "pip ai-service failed" }
}

# --- PM2: chỉ đụng process ss-* ---
$eco = Join-Path $Root "ecosystem.config.cjs"
Write-Host "==> PM2 reload ecosystem (chỉ ss-*)"
$ssNames = @("ss-backend", "ss-queue", "ss-scheduler", "ss-scheduling", "ss-ai", "ss-web")
$hasAny = $false
try {
  $jraw = pm2 jlist 2>$null
  if ($jraw -and $jraw -ne "[]") {
    $existing = $jraw | ConvertFrom-Json
    foreach ($p in @($existing)) {
      if ($ssNames -contains $p.name) { $hasAny = $true; break }
    }
  }
} catch {
  $hasAny = $false
}

if ($hasAny) {
  pm2 reload $eco --update-env
  if ($LASTEXITCODE -ne 0) {
    Write-Host "  reload lỗi — thử delete ss-* rồi start lại"
    foreach ($n in $ssNames) { pm2 delete $n 2>$null }
    pm2 start $eco
    if ($LASTEXITCODE -ne 0) { throw "pm2 start failed" }
  }
} else {
  pm2 start $eco
  if ($LASTEXITCODE -ne 0) { throw "pm2 start failed" }
}

pm2 save
pm2 list

# --- Health ---
Write-Host "==> Chờ web :$WEB_PORT (tối đa ~90s)"
$deadline = (Get-Date).AddSeconds(90)
$ok = $false
while ((Get-Date) -lt $deadline) {
  try {
    $r = Invoke-WebRequest -Uri "http://127.0.0.1:$WEB_PORT/" -UseBasicParsing -TimeoutSec 5
    if ($r.StatusCode -ge 200 -and $r.StatusCode -lt 500) { $ok = $true; break }
  } catch {
    Start-Sleep -Seconds 3
  }
}

if (-not $ok) {
  Write-Host "Web chưa trả lời. Log gần đây:"
  pm2 logs ss-web --lines 40 --nostream
  pm2 logs ss-backend --lines 40 --nostream
  throw "Health check thất bại — mở http://127.0.0.1:$WEB_PORT"
}

Write-Host "==> Deploy xong. Public: $APP_URL"
Write-Host "    pm2 list  — chỉ restart/delete tên bắt đầu ss- ; không đụng process Klear"
