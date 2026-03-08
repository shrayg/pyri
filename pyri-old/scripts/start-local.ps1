# Start Pyri (pyri_2026) stack locally — Claude ports
# Run from repo root: .\scripts\start-local.ps1
# Requires: Docker Desktop running, .env with API keys

$ErrorActionPreference = "Stop"
$repoRoot = Split-Path -Parent (Split-Path -Parent $PSScriptRoot)
Set-Location $repoRoot

# Ensure Docker network exists
$net = docker network inspect pyri_network 2>$null
if (-not $net) {
    Write-Host "Creating Docker network pyri_network..."
    docker network create pyri_network
}

Write-Host "Starting services (docker compose)..."
docker compose -f docker-compose.yml -f docker-compose.claude.yml up -d

if ($LASTEXITCODE -eq 0) {
    Write-Host ""
    Write-Host "Pyri is starting. Wait ~1–2 min for first boot."
    Write-Host "  Web:  http://localhost:8090"
    Write-Host "  AI:   http://localhost:8003/health"
    Write-Host ""
    Write-Host "Stop with: docker compose -f docker-compose.yml -f docker-compose.claude.yml down"
} else {
    Write-Host "Compose failed. Is Docker Desktop running?"
    exit 1
}
