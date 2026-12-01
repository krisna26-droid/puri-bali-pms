<#
.SYNOPSIS
    Starts the Puri Bali PMS Lite Wave 0 Docker Compose stack on Windows.
#>
$ErrorActionPreference = "Stop"

Write-Host "==> Starting Puri Bali PMS Lite (Wave 0)..." -ForegroundColor Cyan

if (-not (Test-Path ".env")) {
    Write-Host "Creating .env from .env.example..." -ForegroundColor Yellow
    Copy-Item ".env.example" ".env"
}

if (-not (Test-Path "backend/.env")) {
    Copy-Item "backend/.env.example" "backend/.env"
}

if (-not (Test-Path "frontend/.env")) {
    Copy-Item "frontend/.env.example" "frontend/.env"
}

docker compose up -d --build

Write-Host ""
Write-Host "Services are starting. Run '.\scripts\health.ps1' to verify readiness." -ForegroundColor Green
Write-Host "  Frontend Shell : http://localhost:5173"
Write-Host "  Backend API    : http://localhost:8000/api/v1/health/ready"
