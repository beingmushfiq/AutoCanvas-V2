# AutoCanvas local bootstrap for Windows (PowerShell 5.1+), on Laragon.
# Idempotent: safe to re-run. Usage: powershell -ExecutionPolicy Bypass -File scripts/bootstrap.ps1
# Start Laragon first (Start All) so MySQL, Redis and Mailpit are running.
# If your MySQL root account has a password, set $env:MYSQL_ROOT_PASSWORD before running.
$ErrorActionPreference = 'Stop'
$root = Split-Path -Parent $PSScriptRoot
Set-Location $root

function Test-Tool($name, $hint) {
    if (-not (Get-Command $name -ErrorAction SilentlyContinue)) {
        throw "Missing '$name'. $hint"
    }
}

# PowerShell 5.1 does not stop on a failing native command, so check exit codes explicitly.
function Invoke-Native([string]$description, [scriptblock]$command) {
    & $command
    if ($LASTEXITCODE -ne 0) { throw "$description failed (exit code $LASTEXITCODE)." }
}

function Test-Port([int]$port) {
    $client = New-Object System.Net.Sockets.TcpClient
    try {
        $connect = $client.BeginConnect('127.0.0.1', $port, $null, $null)
        return $connect.AsyncWaitHandle.WaitOne(1500) -and $client.Connected
    }
    finally {
        $client.Close()
    }
}

Write-Host '== Checking toolchain'
Test-Tool php 'Install PHP 8.5 (Laragon: Menu > PHP > Version).'
Test-Tool composer 'Install Composer 2 (bundled with Laragon).'
Test-Tool node 'Install Node 24 LTS (winget install Schniz.fnm; fnm install 24).'
Test-Tool pnpm 'Enable pnpm with Node 24: corepack enable pnpm'
Test-Tool mysql 'Install Laragon (winget install LeNgocKhoa.Laragon) and use its terminal, or add Laragon''s MySQL bin folder to PATH.'

# Windows PowerShell 5.1 strips embedded double quotes from native-command arguments,
# so ask each runtime for its plain version string and parse it here instead.
$phpVersion = (php -r 'echo PHP_VERSION;')
if ((($phpVersion -split '\.')[0..1] -join '.') -ne '8.5') { throw "PHP 8.5 required, found $phpVersion." }
$nodeVersion = (node -p 'process.versions.node')
if (($nodeVersion -split '\.')[0] -ne '24') {
    Write-Warning "Node 24 LTS is the pinned version; found Node $nodeVersion. Run: fnm use 24"
}

Write-Host '== Checking Laragon services'
if (-not (Test-Port 3306)) { throw 'MySQL is not listening on 3306. Start Laragon (Start All) and re-run.' }
if (-not (Test-Port 6379)) { throw 'Redis is not listening on 6379. In Laragon enable Redis (Menu > Redis), Start All, and re-run.' }
if (-not (Test-Port 1025)) { Write-Warning 'Mailpit is not listening on 1025; outgoing mail fails until it runs (Laragon: Menu > Mailpit).' }

Write-Host '== Creating the local databases and app user'
$rootUser = if ($env:MYSQL_ROOT_USER) { $env:MYSQL_ROOT_USER } else { 'root' }
# MYSQL_PWD keeps the password off the command line (and avoids mysql's warning about it).
$env:MYSQL_PWD = if ($env:MYSQL_ROOT_PASSWORD) { $env:MYSQL_ROOT_PASSWORD } else { '' }
try {
    $sqlFile = (Join-Path $root 'scripts/local-db.sql') -replace '\\', '/'
    # Quoted: PowerShell 5.1 splits an unquoted -h127.0.0.1 at the first dot.
    Invoke-Native 'database setup' { mysql '-h127.0.0.1' "-u$rootUser" -e "source $sqlFile" }
}
finally {
    Remove-Item Env:MYSQL_PWD -ErrorAction SilentlyContinue
}

Write-Host '== Installing API dependencies'
Push-Location apps/api
try {
    Invoke-Native 'composer install' { composer install --no-interaction }
    if (-not (Test-Path .env)) {
        Copy-Item .env.example .env
        Invoke-Native 'key generation' { php artisan key:generate --ansi }
    }
    Invoke-Native 'database migration' { php artisan migrate --ansi --force }
    Invoke-Native 'permission sync' { php artisan autocanvas:sync-permissions }
    Invoke-Native 'media storage setup' { php artisan autocanvas:storage-setup }
}
finally {
    Pop-Location
}

Write-Host '== Installing web dependencies and generating API client'
Invoke-Native 'pnpm install' { pnpm install --frozen-lockfile }
Invoke-Native 'API client generation' { pnpm openapi:generate }

Write-Host ''
Write-Host 'Bootstrap complete. Day to day, .\scripts\dev-local.ps1 starts the Laragon services and everything below.'
Write-Host '  Seed:    cd apps/api; php artisan db:seed        (fictional local accounts)'
Write-Host '  API:     cd apps/api; php artisan serve      -> http://localhost:8000'
Write-Host '  Web:     pnpm --filter @autocanvas/web dev   -> http://localhost:5173'
Write-Host '  Jobs:    cd apps/api; php artisan queue:work --queue=default,media,publishing,feeds,ai,sync,automation,whatsapp,website'
Write-Host '  Timers:  cd apps/api; php artisan schedule:work'
Write-Host '  Mailpit: http://localhost:8025'
Write-Host '  Checks:  pnpm check; cd apps/api; composer check'
