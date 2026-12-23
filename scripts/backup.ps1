# Creates a PostgreSQL dump and an archive of the object storage bucket.
# Usage: powershell -ExecutionPolicy Bypass -File scripts\backup.ps1

param(
    [string]$Database = $(if ($env:POSTGRES_DB) { $env:POSTGRES_DB } else { "saas_kit" }),
    [string]$User = $(if ($env:POSTGRES_USER) { $env:POSTGRES_USER } else { "saas" }),
    [string]$Bucket = $(if ($env:AWS_BUCKET) { $env:AWS_BUCKET } else { "saas-kit" })
)

$ErrorActionPreference = "Stop"
$root = Split-Path -Parent $PSScriptRoot
Set-Location $root

$dockerBin = "C:\Users\CodersBucket\AppData\Local\Programs\DockerDesktop\resources\bin"
if (-not (Get-Command docker -ErrorAction SilentlyContinue) -and (Test-Path $dockerBin)) {
    $env:Path = "$dockerBin;$env:Path"
}

$stamp = Get-Date -Format "yyyyMMdd-HHmmss"
$dir = Join-Path $root "backups\$stamp"
New-Item -ItemType Directory -Force -Path $dir | Out-Null

$dump = Join-Path $dir "database.dump"
docker compose exec -T postgres pg_dump -U $User -d $Database -Fc -f /tmp/backup.dump
if ($LASTEXITCODE -ne 0) { throw "Database dump failed." }
docker compose cp postgres:/tmp/backup.dump $dump
docker compose exec -T postgres rm -f /tmp/backup.dump

$storageDir = Join-Path $dir "storage"
New-Item -ItemType Directory -Force -Path $storageDir | Out-Null
$access = if ($env:AWS_ACCESS_KEY_ID) { $env:AWS_ACCESS_KEY_ID } else { "saas" }
$secret = if ($env:AWS_SECRET_ACCESS_KEY) { $env:AWS_SECRET_ACCESS_KEY } else { "secretsecret" }
docker run --rm --network saas-kit_default `
    -e AWS_ACCESS_KEY_ID=$access -e AWS_SECRET_ACCESS_KEY=$secret -e AWS_DEFAULT_REGION=us-east-1 `
    -v "${storageDir}:/backup" amazon/aws-cli:latest `
    --endpoint-url http://storage:9000 s3 sync "s3://$Bucket" /backup
if ($LASTEXITCODE -ne 0) { throw "Object storage backup failed." }

Write-Host "Backup written to $dir"
