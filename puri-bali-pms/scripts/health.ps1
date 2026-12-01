<#
.SYNOPSIS
    Verifies container status, application liveness, and MySQL/Redis readiness.
#>
$ErrorActionPreference = "Stop"

Write-Host "==> Docker Compose Service Status:" -ForegroundColor Cyan
docker compose ps

Write-Host ""
Write-Host "==> Backend Liveness (/api/v1/health/live):" -ForegroundColor Cyan
Invoke-RestMethod -Uri "http://localhost:8000/api/v1/health/live" -Method Get | ConvertTo-Json -Depth 6

Write-Host ""
Write-Host "==> Infrastructure Readiness (/api/v1/health/ready):" -ForegroundColor Cyan
Invoke-RestMethod -Uri "http://localhost:8000/api/v1/health/ready" -Method Get | ConvertTo-Json -Depth 6
