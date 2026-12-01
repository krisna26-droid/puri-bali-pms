<#
.SYNOPSIS
    Stops the Puri Bali PMS Lite Wave 0 Docker Compose stack cleanly.
#>
$ErrorActionPreference = "Stop"

param(
    [switch]$PurgeVolumes
)

Write-Host "==> Stopping Puri Bali PMS Lite (Wave 0)..." -ForegroundColor Cyan

if ($PurgeVolumes) {
    docker compose down -v --remove-orphans
    Write-Host "Stopped and removed Docker volumes." -ForegroundColor Yellow
} else {
    docker compose down --remove-orphans
    Write-Host "Stopped cleanly (MySQL and Redis volumes preserved)." -ForegroundColor Green
}
