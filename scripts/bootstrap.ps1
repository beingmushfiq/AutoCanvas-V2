# AutoCanvas local bootstrap for Windows (PowerShell 5.1+).
# Idempotent: safe to re-run. Usage: powershell -ExecutionPolicy Bypass -File scripts/bootstrap.ps1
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

Write-Host '== Checking toolchain'
Test-Tool php 'Install PHP 8.5.'
Test-Tool composer 'Install Composer 2.'
Test-Tool node 'Install Node 24 LTS (winget install Schniz.fnm; fnm install 24).'
Test-Tool pnpm 'Enable pnpm with Node 24: corepack enable pnpm'
Test-Tool docker 'Install Docker Desktop (winget install Docker.DockerDesktop).'

# Windows PowerShell 5.1 strips embedded double quotes from native-command arguments,
# so ask each runtime for its plain version string and parse it here instead.
$phpVersion = (php -r 'echo PHP_VERSION;')
if ((($phpVersion -split '\.')[0..1] -join '.') -ne '8.5') { throw "PHP 8.5 required, found $phpVersion." }
$nodeVersion = (node -p 'process.versions.node')
if (($nodeVersion -split '\.')[0] -ne '24') {
    Write-Warning "Node 24 LTS is the pinned version; found Node $nodeVersion. Run: fnm use 24"
}

# Under 'Stop', PowerShell 5.1 turns a native command's stderr into a terminating error,
# so relax it just for this probe and judge by the exit code.
$ErrorActionPreference = 'Continue'
docker info *> $null
$dockerExit = $LASTEXITCODE
$ErrorActionPreference = 'Stop'
if ($dockerExit -ne 0) { throw 'Docker is installed but not running. Start Docker Desktop, wait until it says "Engine running", then re-run.' }

Write-Host '== Starting MySQL, Redis, Mailpit and SeaweedFS'
Invoke-Native 'docker compose up' { docker compose -f infrastructure/docker-compose.dev.yml up -d --wait }

Write-Host '== Installing API dependencies'
Push-Location apps/api
try {
    Invoke-Native 'composer install' { composer install --no-interaction }
    if (-not (Test-Path .env)) {
        Copy-Item .env.example .env
        Invoke-Native 'key generation' { php artisan key:generate --ansi }
    }
    Invoke-Native 'database migration' { php artisan migrate --ansi --force }
    Invoke-Native 'media storage setup' { php artisan autocanvas:storage-setup }
}
finally {
    Pop-Location
}

Write-Host '== Installing web dependencies and generating API client'
Invoke-Native 'pnpm install' { pnpm install --frozen-lockfile }
Invoke-Native 'API client generation' { pnpm openapi:generate }

Write-Host ''
Write-Host 'Bootstrap complete.'
Write-Host '  API:     cd apps/api; php artisan serve      -> http://localhost:8000'
Write-Host '  Web:     pnpm --filter @autocanvas/web dev   -> http://localhost:5173'
Write-Host '  Jobs:    cd apps/api; php artisan queue:work --queue=default,media,publishing,feeds,ai,sync,automation,whatsapp,website'
Write-Host '  Timers:  cd apps/api; php artisan schedule:work'
Write-Host '  Mailpit: http://localhost:8025'
Write-Host '  Checks:  pnpm check; cd apps/api; composer check'
