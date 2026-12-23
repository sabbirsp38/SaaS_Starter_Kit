# Restores a backup created by scripts\backup.ps1.
# Usage: powershell -ExecutionPolicy Bypass -File scripts\restore.ps1 -Backup backups\20261222-120000
# Restore into another database with -Database saas_kit_restore_check to verify a backup safely.

param(
    [Parameter(Mandatory = $true)][string]$Backup,
    [string]$Database = $(if ($env:POSTGRES_DB) { $env:POSTGRES_DB } else { "saas_kit" }),
    [string]$User = $(if ($env:POSTGRES_USER) { $env:POSTGRES_USER } else { "saas" }),
    [string]$Bucket = $(if ($env:AWS_BUCKET) { $env:AWS_BUCKET } else { "saas-kit" }),
    [switch]$SkipStorage
)

$ErrorActionPreference = "Stop"
$root = Split-Path -Parent $PSScriptRoot
Set-Location $root

$dockerBin = "C:\Users\CodersBucket\AppData\Local\Programs\DockerDesktop\resources\bin"
if (-not (Get-Command docker -ErrorAction SilentlyContinue) -and (Test-Path $dockerBin)) {
    $env:Path = "$dockerBin;$env:Path"
}

$backupPath = (Resolve-Path $Backup).Path
$dump = Join-Path $backupPath "database.dump"
if (-not (Test-Path $dump)) { throw "No database.dump found in $backupPath" }

$exists = docker compose exec -T postgres psql -U $User -d postgres -tAc "SELECT 1 FROM pg_database WHERE datname = '$Database'"
if ("$exists".Trim() -ne "1") {
    docker compose exec -T postgres createdb -U $User $Database
}

docker compose cp $dump postgres:/tmp/restore.dump
docker compose exec -T postgres pg_restore -U $User -d $Database --clean --if-exists --no-owner /tmp/restore.dump
if ($LASTEXITCODE -ne 0) { throw "Database restore failed." }
docker compose exec -T postgres rm -f /tmp/restore.dump

$storageDir = Join-Path $backupPath "storage"
if (-not $SkipStorage -and (Test-Path $storageDir)) {
    $access = if ($env:AWS_ACCESS_KEY_ID) { $env:AWS_ACCESS_KEY_ID } else { "saas" }
    $secret = if ($env:AWS_SECRET_ACCESS_KEY) { $env:AWS_SECRET_ACCESS_KEY } else { "secretsecret" }
    docker run --rm --network saas-kit_default `
        -e AWS_ACCESS_KEY_ID=$access -e AWS_SECRET_ACCESS_KEY=$secret -e AWS_DEFAULT_REGION=us-east-1 `
        -v "${storageDir}:/backup" amazon/aws-cli:latest `
        --endpoint-url http://storage:9000 s3 sync /backup "s3://$Bucket"
    if ($LASTEXITCODE -ne 0) { throw "Object storage restore failed." }
}

Write-Host "Restored $backupPath into database $Database"
