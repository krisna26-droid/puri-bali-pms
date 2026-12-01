<#
.SYNOPSIS
    Upgrades workspace to Wave 3 (Mobile Housekeeping 6-State & Maintenance/OOS/OOO), runs all tests, and re-seeds demo data.
#>
$ErrorActionPreference = "Stop"

Write-Host "==> [1/4] Running Wave 3 migrations & seeders..." -ForegroundColor Cyan
docker compose exec -T backend php artisan migrate --force --no-interaction
docker compose exec -T backend php artisan db:seed --force --no-interaction

Write-Host "==> [2/4] Clearing Laravel caches..." -ForegroundColor Cyan
docker compose exec -T backend php artisan optimize:clear

Write-Host "==> [3/4] Running full automated test suite (PHPUnit + Vitest + Vite build)..." -ForegroundColor Cyan
powershell -ExecutionPolicy Bypass -File .\scripts\test.ps1

Write-Host "==> [4/4] Re-seeding demo data cleanly for browser testing..." -ForegroundColor Cyan
docker compose exec -T backend php artisan db:seed --force --no-interaction

Write-Host ""
Write-Host "Wave 3 upgrade complete! Open http://localhost:5173/housekeeping and http://localhost:5173/maintenance" -ForegroundColor Green
