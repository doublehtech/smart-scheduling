# Deploy tay trên VPS Windows (cùng kiểu Klear Money).
# Chạy trong thư mục repo đã sync, ví dụ: C:\smart-scheduling
#   powershell -ExecutionPolicy Bypass -File .\scripts\deploy-vps.ps1

$ErrorActionPreference = "Stop"

$Root = Resolve-Path (Join-Path $PSScriptRoot "..")
Set-Location $Root

Write-Host "==> Thư mục: $Root"

if (-not (Test-Path (Join-Path $Root "docker-compose.yml"))) {
  throw "Không thấy docker-compose.yml"
}
if (-not (Test-Path (Join-Path $Root "docker-compose.prod.yml"))) {
  throw "Không thấy docker-compose.prod.yml"
}
if (-not (Test-Path (Join-Path $Root ".env"))) {
  throw "Thiếu .env — copy từ .env.example rồi điền WEB_PORT, APP_URL, DOCKER_DB_PASSWORD"
}

Write-Host "==> docker compose up -d --build"
docker compose -f docker-compose.yml -f docker-compose.prod.yml up -d --build
if ($LASTEXITCODE -ne 0) { throw "docker compose up failed" }

Write-Host "==> Chờ backend healthy..."
$deadline = (Get-Date).AddMinutes(3)
$healthy = $false
while ((Get-Date) -lt $deadline) {
  $cid = (docker compose -f docker-compose.yml -f docker-compose.prod.yml ps -q backend 2>$null)
  if ($cid) {
    $health = (docker inspect --format '{{if .State.Health}}{{.State.Health.Status}}{{else}}{{.State.Status}}{{end}}' $cid 2>$null)
    Write-Host "  backend: $health"
    if ($health -eq "healthy") { $healthy = $true; break }
  }
  Start-Sleep -Seconds 5
}

if (-not $healthy) {
  docker compose -f docker-compose.yml -f docker-compose.prod.yml logs --tail=80 backend
  throw "Backend không healthy kịp"
}

docker compose -f docker-compose.yml -f docker-compose.prod.yml ps
Write-Host "==> Deploy xong."
