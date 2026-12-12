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
  if (-not $c) { throw "Command '$Name' not found in PATH. Install it, reopen shell / restart runner." }
  return $c.Source
}

# PHP may print "Module already loaded" to stderr; PS Stop mode treats that as a terminating error.
function Invoke-PhpArtisan {
  param(
    [Parameter(Mandatory = $true)][string]$Php,
    [Parameter(Mandatory = $true)][string[]]$ArtisanArgs,
    [string]$FailMessage = "artisan failed"
  )
  $prev = $ErrorActionPreference
  $ErrorActionPreference = "Continue"
  & $Php @ArtisanArgs 2>&1 | ForEach-Object {
    $line = "$_"
    if ($line -match '^\s*PHP Warning:') { return }
    Write-Host $line
  }
  $code = $LASTEXITCODE
  $ErrorActionPreference = $prev
  if ($code -ne 0) { throw $FailMessage }
}

Write-Host "==> Root: $Root"
Write-Host "==> Mode: native Windows (PM2), no Docker"

if (-not (Test-Path (Join-Path $Root ".env"))) {
  throw "Missing $Root\.env - copy from .env.example (WEB_PORT, APP_URL)"
}
if (-not (Test-Path (Join-Path $Root "Be_tao_lich\.env"))) {
  throw "Missing Be_tao_lich\.env - copy from Be_tao_lich\.env.example (DB_*, APP_KEY, FRONTEND_URL)"
}

$rootEnv = Read-DotEnv (Join-Path $Root ".env")
$WEB_PORT = if ($rootEnv["WEB_PORT"]) { $rootEnv["WEB_PORT"] } else { "8088" }
$APP_URL = if ($rootEnv["APP_URL"]) { $rootEnv["APP_URL"] } else { "http://localhost:$WEB_PORT" }
$PHP = if ($rootEnv["PHP_BINARY"]) { $rootEnv["PHP_BINARY"] } else { "C:\php83\php.exe" }
if (-not (Test-Path $PHP)) {
  $phpCmd = Get-Command php -ErrorAction SilentlyContinue
  if ($phpCmd) { $PHP = $phpCmd.Source } else { throw "PHP not found ($PHP). Set PHP_BINARY in .env" }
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
Invoke-PhpArtisan -Php $PHP -ArtisanArgs @("artisan", "migrate", "--force") -FailMessage "artisan migrate failed"
Invoke-PhpArtisan -Php $PHP -ArtisanArgs @("artisan", "storage:link") -FailMessage "artisan storage:link failed"
Invoke-PhpArtisan -Php $PHP -ArtisanArgs @("artisan", "config:cache") -FailMessage "artisan config:cache failed"
Invoke-PhpArtisan -Php $PHP -ArtisanArgs @("artisan", "route:cache") -FailMessage "artisan route:cache failed"
Invoke-PhpArtisan -Php $PHP -ArtisanArgs @("artisan", "view:cache") -FailMessage "artisan view:cache failed"
Pop-Location

# --- Frontend build (VITE_API_URL=/api → cùng origin với gateway) ---
Write-Host "==> npm ci + build (smart-scheduling)"
Push-Location (Join-Path $Root "smart-scheduling")
if (-not (Test-Path "package-lock.json")) { throw "Missing smart-scheduling/package-lock.json" }
npm ci
if ($LASTEXITCODE -ne 0) { throw "npm ci failed" }
$env:VITE_API_URL = "/api"
npm run build
if ($LASTEXITCODE -ne 0) { throw "npm run build failed" }
if (-not (Test-Path "dist\index.html")) { throw "Build OK but missing dist/index.html" }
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
    Write-Host "  reload failed - delete ss-* then start again"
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
Write-Host "==> Waiting for web :$WEB_PORT (max ~90s)"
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
  Write-Host "Web not responding. Recent logs:"
  pm2 logs ss-web --lines 40 --nostream
  pm2 logs ss-backend --lines 40 --nostream
  throw "Health check failed - open http://127.0.0.1:$WEB_PORT"
}

Write-Host "==> Deploy done. Public: $APP_URL"
Write-Host "    pm2 list - only restart/delete ss-* names; do not touch Klear processes"
