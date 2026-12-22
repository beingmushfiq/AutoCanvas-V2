#Requires -Version 5.1
<#
.SYNOPSIS
  Starts AutoCanvas locally using native Laragon services (zero Docker required).
.DESCRIPTION
  Checks/starts Laragon MySQL (3306), Redis (6379), and Mailpit (1025/8025),
  ensures local signed media storage is ready, and launches the API, queue worker,
  scheduler, and Vite web app in separate background PowerShell windows.
#>
param(
    [string]$LaragonRoot = "C:\laragon",
    [switch]$ServicesOnly
)

$ErrorActionPreference = "Stop"
$RepoRoot = Resolve-Path "$PSScriptRoot\.."

function Test-Port([int]$Port) {
    $conn = Get-NetTCPConnection -State Listen -LocalPort $Port -ErrorAction SilentlyContinue | Select-Object -First 1
    return $null -ne $conn
}

function Start-LaragonBinary([string]$Name, [int]$Port, [string]$Exe, [string[]]$ArgsList) {
    if (Test-Port $Port) {
        Write-Host "[OK] $Name already listening on port $Port" -ForegroundColor Green
        return
    }
    if (-not (Test-Path $Exe)) {
        throw "Could not find $Name binary at $Exe. Install or start it via Laragon."
    }
    Write-Host "[..] Starting $Name on port $Port..." -ForegroundColor Cyan
    Start-Process -FilePath $Exe -ArgumentList $ArgsList -WindowStyle Hidden
    for ($i = 0; $i -lt 30; $i++) {
        Start-Sleep -Milliseconds 500
        if (Test-Port $Port) {
            Write-Host "[OK] $Name listening on port $Port" -ForegroundColor Green
            return
        }
    }
    throw "$Name did not start on port $Port within 15 seconds."
}

$mysqlExe = Get-ChildItem "$LaragonRoot\bin\mysql\*\bin\mysqld.exe" -ErrorAction SilentlyContinue | Select-Object -First 1
$mysqlIni = Get-ChildItem "$LaragonRoot\bin\mysql\*\my.ini" -ErrorAction SilentlyContinue | Select-Object -First 1
$redisExe = Get-ChildItem "$LaragonRoot\bin\redis\*\redis-server.exe" -ErrorAction SilentlyContinue | Select-Object -First 1
$mailpitExe = Get-ChildItem "$LaragonRoot\bin\mailpit\*\mailpit.exe" -ErrorAction SilentlyContinue | Select-Object -First 1

if ($null -eq $mysqlExe) { throw "Laragon MySQL not found under $LaragonRoot\bin\mysql" }
if ($null -eq $redisExe) { throw "Laragon Redis not found under $LaragonRoot\bin\redis" }
if ($null -eq $mailpitExe) { throw "Laragon Mailpit not found under $LaragonRoot\bin\mailpit" }

$mysqlArgs = if ($null -ne $mysqlIni) { @("--defaults-file=$($mysqlIni.FullName)") } else { @() }
Start-LaragonBinary "MySQL" 3306 $mysqlExe.FullName $mysqlArgs
Start-LaragonBinary "Redis" 6379 $redisExe.FullName @("--port", "6379", "--bind", "127.0.0.1")
Start-LaragonBinary "Mailpit" 1025 $mailpitExe.FullName @("--listen", "127.0.0.1:8025", "--smtp", "127.0.0.1:1025")

Write-Host "[..] Verifying local private media storage..." -ForegroundColor Cyan
Push-Location "$RepoRoot\apps\api"
try {
    php artisan autocanvas:storage-setup
    if ($LASTEXITCODE -ne 0) { throw "autocanvas:storage-setup failed" }
} finally {
    Pop-Location
}

if ($ServicesOnly) {
    Write-Host "[DONE] Laragon services are running (MySQL :3306, Redis :6379, Mailpit :1025/:8025)." -ForegroundColor Green
    exit 0
}

Write-Host "[..] Launching API, queue worker, scheduler, and Vite dev server..." -ForegroundColor Cyan
Start-Process powershell -ArgumentList "-NoExit", "-Command", "Set-Location '$RepoRoot\apps\api'; php artisan serve --host=127.0.0.1 --port=8000"
Start-Process powershell -ArgumentList "-NoExit", "-Command", "Set-Location '$RepoRoot\apps\api'; php artisan queue:work --queue=default,media,publishing,feeds,ai,sync,automation,whatsapp,website"
Start-Process powershell -ArgumentList "-NoExit", "-Command", "Set-Location '$RepoRoot\apps\api'; php artisan schedule:work"
Start-Process powershell -ArgumentList "-NoExit", "-Command", "Set-Location '$RepoRoot'; pnpm --filter @autocanvas/web dev"

Write-Host "[DONE] AutoCanvas local stack launched!" -ForegroundColor Green
Write-Host "  Web App:  http://localhost:5173"
Write-Host "  API:      http://127.0.0.1:8000/api/v1/health/ready"
Write-Host "  Mailpit:  http://127.0.0.1:8025"
