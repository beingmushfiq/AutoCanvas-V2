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

Write-Host '== Checking toolchain'
Test-Tool php 'Install PHP 8.5.'
Test-Tool composer 'Install Composer 2.'
Test-Tool node 'Install Node 24 LTS (winget install Schniz.fnm; fnm install 24).'
Test-Tool pnpm 'Install pnpm (npm install -g pnpm).'
Test-Tool docker 'Install Docker Desktop (winget install Docker.DockerDesktop).'

$phpVersion = (php -r 'echo PHP_MAJOR_VERSION.".".PHP_MINOR_VERSION;')
if ($phpVersion -ne '8.5') { throw "PHP 8.5 required, found $phpVersion." }
$nodeMajor = (node -p 'process.versions.node.split(".")[0]')
if ($nodeMajor -ne '24') { Write-Warning "Node 24 LTS is the pinned version; found Node $nodeMajor. Run: fnm use 24" }

Write-Host '== Starting MySQL, Redis and Mailpit'
docker compose -f infrastructure/docker-compose.dev.yml up -d --wait

Write-Host '== Installing API dependencies'
Push-Location apps/api
composer install --no-interaction
if (-not (Test-Path .env)) {
    Copy-Item .env.example .env
    php artisan key:generate --ansi
}
php artisan migrate --ansi
Pop-Location

Write-Host '== Installing web dependencies and generating API client'
pnpm install --frozen-lockfile
pnpm openapi:generate

Write-Host ''
Write-Host 'Bootstrap complete.'
Write-Host '  API:     cd apps/api; php artisan serve      -> http://localhost:8000'
Write-Host '  Web:     pnpm --filter @autocanvas/web dev   -> http://localhost:5173'
Write-Host '  Mailpit: http://localhost:8025'
Write-Host '  Checks:  pnpm check; cd apps/api; composer check'
