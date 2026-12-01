<#
.SYNOPSIS
    Upgrades an existing Wave 0 Docker environment to Wave 1 (Sanctum, 17 migrations, Wave1DemoSeeder, tests).
#>
$ErrorActionPreference = "Stop"

Write-Host "==> [1/4] Updating Composer dependencies (laravel/sanctum)..." -ForegroundColor Cyan
docker compose exec -T backend composer update laravel/sanctum --no-interaction --prefer-dist

Write-Host "==> [2/4] Running Wave 1 migrations & idempotent Wave1DemoSeeder..." -ForegroundColor Cyan
docker compose exec -T backend php artisan migrate --force --no-interaction
docker compose exec -T backend php artisan db:seed --force --no-interaction

Write-Host "==> [3/4] Clearing Laravel caches..." -ForegroundColor Cyan
docker compose exec -T backend php artisan optimize:clear

Write-Host "==> [4/4] Running full automated test suite (PHPUnit + Vitest + Vite build)..." -ForegroundColor Cyan
powershell -ExecutionPolicy Bypass -File .\scripts\test.ps1

Write-Host ""
Write-Host "Wave 1 upgrade complete! Open http://localhost:5173/login (admin@puribali.local / PuriBali2026!)" -ForegroundColor Green
