<#
.SYNOPSIS
    Executes all Wave 0 automated tests (Laravel PHPUnit + Vue Vitest + Vite production build).
#>
$ErrorActionPreference = "Stop"

Write-Host "==> [1/3] Running Laravel Backend Tests (PHPUnit)..." -ForegroundColor Cyan
docker compose exec -T backend php artisan test

Write-Host ""
Write-Host "==> [2/3] Running Vue 3 Frontend Tests (Vitest)..." -ForegroundColor Cyan
docker compose exec -T frontend npm run test

Write-Host ""
Write-Host "==> [3/3] Verifying Vue 3 Production Build (Vite)..." -ForegroundColor Cyan
docker compose exec -T frontend npm run build

Write-Host ""
Write-Host "All Wave 0 automated test suites passed!" -ForegroundColor Green
