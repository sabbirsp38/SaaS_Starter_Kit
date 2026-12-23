# One-command local setup for Windows PowerShell.
# Usage: powershell -ExecutionPolicy Bypass -File scripts\setup.ps1
# Add -Docker to run the API, queue worker and web app inside Docker as well.

param(
    [switch]$Docker
)

$ErrorActionPreference = "Stop"
$root = Split-Path -Parent $PSScriptRoot
Set-Location $root

$dockerBin = "C:\Users\CodersBucket\AppData\Local\Programs\DockerDesktop\resources\bin"
if (-not (Get-Command docker -ErrorAction SilentlyContinue) -and (Test-Path $dockerBin)) {
    $env:Path = "$dockerBin;$env:Path"
}

if (-not (Get-Command docker -ErrorAction SilentlyContinue)) {
    throw "Docker is required. Install Docker Desktop and run this script again."
}

if (Test-Path "D:\xampp\php\php.exe") {
    $env:Path = "D:\xampp\php;$env:Path"
}

Write-Host "Starting PostgreSQL, Redis, Mailpit and object storage..."
docker compose up -d --wait postgres redis mailpit storage
if ($LASTEXITCODE -ne 0) { throw "Docker services failed to start." }
docker compose up storage-init

$apiEnv = Join-Path $root "apps\api\.env"
if (-not (Test-Path $apiEnv)) {
    Copy-Item (Join-Path $root "apps\api\.env.example") $apiEnv
}

if ($Docker) {
    docker compose --profile app up -d --build
    if ($LASTEXITCODE -ne 0) { throw "Application containers failed to start." }
    Write-Host ""
    Write-Host "Web:     http://localhost:3000"
    Write-Host "API:     http://localhost:8000"
    Write-Host "Mailpit: http://localhost:8025"
    exit 0
}

Push-Location apps\api
composer install --no-interaction
if (-not (Select-String -Path .env -Pattern '^APP_KEY=base64:' -Quiet)) {
    php artisan key:generate
}
php artisan migrate --force
php artisan db:seed --force
php artisan storage:link --force 2>$null
Pop-Location

Push-Location apps\web
npm ci
Pop-Location

Write-Host ""
Write-Host "Setup complete. Start the application in three terminals:"
Write-Host "  cd apps\api; php artisan serve"
Write-Host "  cd apps\api; php artisan queue:work --tries=3 --backoff=10"
Write-Host "  cd apps\web; npm run dev"
Write-Host ""
Write-Host "Web: http://localhost:3000"
Write-Host "Seeded accounts use the password from SEED_PASSWORD (default Password123!):"
Write-Host "  admin@example.com, owner@example.com, member@example.com, team-admin@example.com"
