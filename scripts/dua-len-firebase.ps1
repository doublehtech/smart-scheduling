# Dua giao dien len Firebase Hosting; backend la ban Docker (du lieu gia) mo qua Cloudflare.
# Dung:  powershell -ExecutionPolicy Bypass -File .\scripts\dua-len-firebase.ps1 -Project <ma-du-an-firebase>
# Chay xong GIU may bat va Docker chay. Moi lan chay lai tao link backend moi va deploy lai.
param([Parameter(Mandatory = $true)][string]$Project)

$ErrorActionPreference = 'Stop'
$projectRoot = Split-Path -Parent $PSScriptRoot
$fe = Join-Path $projectRoot 'smart-scheduling'

$cf = 'C:\Program Files (x86)\cloudflared\cloudflared.exe'
if (-not $cf) { $cf = 'C:\Program Files (x86)\cloudflared\cloudflared.exe' }
if (-not (Test-Path $cf)) { throw 'Chua cai cloudflared.' }
if (-not (Get-Command firebase -ErrorAction SilentlyContinue)) { throw 'Chua cai Firebase CLI: npm install -g firebase-tools, roi firebase login' }

Push-Location $projectRoot
try {
    $webBinding = docker compose port web 80
    if ($LASTEXITCODE -ne 0 -or -not $webBinding -or $webBinding -notmatch ':(\d+)\s*$') {
        throw 'Khong lay duoc cong web Docker. Hay chay: docker compose up -d'
    }
    $webPort = $Matches[1]
}
finally { Pop-Location }

try { Invoke-WebRequest "http://127.0.0.1:$webPort" -UseBasicParsing -TimeoutSec 5 | Out-Null }
catch { throw "Khong ket noi duoc web Docker tai cong $webPort. Hay chay: docker compose up -d" }

Write-Host "1/3 Mo duong ham toi backend Docker (cong $webPort)..."
$log = Join-Path $env:TEMP ("cf_firebase_{0}.log" -f [guid]::NewGuid().ToString('N'))
$tunnel = Start-Process -FilePath $cf -ArgumentList "tunnel --url http://127.0.0.1:$webPort" -RedirectStandardError $log -WindowStyle Minimized -PassThru
$api = $null
foreach ($i in 1..60) {
    Start-Sleep -Milliseconds 750
    if (-not (Get-Process -Id $tunnel.Id -ErrorAction SilentlyContinue)) { break }
    $m = Select-String -Path $log -Pattern 'https://[a-z0-9-]+\.trycloudflare\.com' -ErrorAction SilentlyContinue | Select-Object -First 1
    if ($m) { $api = $m.Matches[0].Value; break }
}
if (-not $api) {
    $details = if (Test-Path $log) { (Get-Content $log -Tail 10) -join [Environment]::NewLine } else { 'Khong co log Cloudflare.' }
    Stop-Process -Id $tunnel.Id -ErrorAction SilentlyContinue
    if ($details -match 'status 429') {
        throw "Cloudflare gioi han tao quick tunnel (HTTP 429). Doi truoc khi thu lai. Log: $log`n$details"
    }
    throw "Khong lay duoc link duong ham. Log: $log`n$details"
}
Write-Host "    Backend: $api"

$tunnelReady = $false
foreach ($i in 1..10) {
    if (-not (Get-Process -Id $tunnel.Id -ErrorAction SilentlyContinue)) { break }
    try {
        Invoke-WebRequest "$api/" -UseBasicParsing -TimeoutSec 5 | Out-Null
        $tunnelReady = $true
        break
    }
    catch { Start-Sleep -Seconds 1 }
}
if (-not $tunnelReady) {
    Stop-Process -Id $tunnel.Id -ErrorAction SilentlyContinue
    throw "Tunnel $api khong truy cap duoc web Docker tai cong $webPort; khong deploy frontend de tranh dua len link backend hong."
}

Push-Location $fe
try {
    Write-Host '2/3 Build giao dien...'
    $env:VITE_API_URL = "$api/api"
    npm run build
    if ($LASTEXITCODE -ne 0) { throw 'Build loi.' }

    Write-Host '3/3 Deploy len Firebase Hosting...'
    firebase deploy --only hosting --project $Project
    if ($LASTEXITCODE -ne 0) { throw 'Deploy loi.' }
}
catch { Stop-Process -Id $tunnel.Id -ErrorAction SilentlyContinue; throw }
finally { Remove-Item Env:VITE_API_URL -ErrorAction SilentlyContinue; Pop-Location }

Write-Host ''
Write-Host "Web:  https://$Project.web.app"
Write-Host "Tat link backend khi xong:  Stop-Process -Id $($tunnel.Id)"
