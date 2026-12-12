# Chuyen he thong giua database DEMO va database THAT.
#   powershell -ExecutionPolicy Bypass -File scripts\chuyen-db.ps1 demo   nap lai du lieu demo va tro toi smart_scheduling_demo
#   powershell -ExecutionPolicy Bypass -File scripts\chuyen-db.ps1 that   tro lai smart_scheduling
# Che do demo dat MAIL_MAILER=log de khong gui email that. Sau khi chay: tat va mo lai dich vu Tro ly AI.
param([Parameter(Mandatory = $true)][ValidateSet('demo', 'that')][string]$CheDo)
$ErrorActionPreference = 'Stop'
$goc = Split-Path -Parent $PSScriptRoot
$be = Join-Path $goc 'Be_tao_lich'
$php = 'C:\php83\php.exe'
$luu = Join-Path $be 'database\demo\.mail_truoc_demo'
$utf8 = New-Object System.Text.UTF8Encoding($false)

function Get-GiaTri($file, $khoa) {
    $m = [regex]::Match([IO.File]::ReadAllText($file), "(?m)^$khoa=([^\r\n]*)")
    if ($m.Success) { return $m.Groups[1].Value }
    return $null
}
function Set-GiaTri($file, $khoa, $giaTri) {
    $nd = [IO.File]::ReadAllText($file)
    if ($nd -notmatch "(?m)^$khoa=") { throw "Khong thay dong $khoa trong $file" }
    [IO.File]::WriteAllText($file, [regex]::Replace($nd, "(?m)^$khoa=[^\r\n]*", "$khoa=$giaTri"), $utf8)
}

$envBe = Join-Path $be '.env'
$envAi = Join-Path $goc 'ai-service\.env'

if ($CheDo -eq 'demo') {
    & $php (Join-Path $be 'database\demo\nap.php')
    if ($LASTEXITCODE -ne 0) { throw 'Nap du lieu demo that bai, giu nguyen cau hinh cu.' }
    if (-not (Test-Path $luu)) { [IO.File]::WriteAllText($luu, (Get-GiaTri $envBe 'MAIL_MAILER'), $utf8) }
    $db = 'smart_scheduling_demo'
    Set-GiaTri $envBe 'MAIL_MAILER' 'log'
} else {
    $db = 'smart_scheduling'
    if (Test-Path $luu) {
        Set-GiaTri $envBe 'MAIL_MAILER' ([IO.File]::ReadAllText($luu))
        Remove-Item $luu
    }
}
Set-GiaTri $envBe 'DB_DATABASE' $db
Set-GiaTri $envAi 'AI_DB_DATABASE' $db

Push-Location $be
try {
    & $php artisan config:cache
    & $php artisan cache:clear
} finally { Pop-Location }

Write-Host ''
Write-Host "DANG DUNG DATABASE: $db"
Write-Host 'Nho: tat va mo lai cua so "SS Tro ly AI 8003" va "SS Queue" (neu dang chay); dang nhap lai tren web.'
