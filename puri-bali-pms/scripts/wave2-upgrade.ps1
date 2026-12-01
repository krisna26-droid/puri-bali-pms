<#
.SYNOPSIS
    Upgrades workspace to Wave 2 (Reservations, Tape Chart, Front Desk, Dashboard), runs tests, and leaves demo data seeded.
#>
$ErrorActionPreference = "Stop"

Write-Host "==> [1/4] Running Wave 2 migrations & demo seeders..." -ForegroundColor Cyan
docker compose exec -T backend php artisan migrate --force --no-interaction
docker compose exec -T backend php artisan db:seed --force --no-interaction

Write-Host "==> [2/4] Clearing Laravel caches..." -ForegroundColor Cyan
docker compose exec -T backend php artisan optimize:clear

Write-Host "==> [3/4] Running full automated test suite (PHPUnit + Vitest + Vite build)..." -ForegroundColor Cyan
powershell -ExecutionPolicy Bypass -File .\scripts\test.ps1

Write-Host "==> [4/4] Re-seeding demo data cleanly for browser testing..." -ForegroundColor Cyan
docker compose exec -T backend php artisan db:seed --force --no-interaction

Write-Host ""
Write-Host "Wave 2 upgrade complete! Open http://localhost:5173/login (admin@puribali.local / PuriBali2026!)" -ForegroundColor Green
Write-Host "  - Operational Dashboard : http://localhost:5173/dashboard"
Write-Host "  - Interactive Tape Chart: http://localhost:5173/tape-chart"
Write-Host "  - Front Desk Hub (4-Gate): http://localhost:5173/front-desk"
