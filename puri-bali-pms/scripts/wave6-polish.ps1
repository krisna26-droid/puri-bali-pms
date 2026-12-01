$ErrorActionPreference = "Stop"

Write-Host "==> [1/4] Rebuilding & refreshing Docker containers..." -ForegroundColor Cyan
docker compose up -d --build --force-recreate backend nginx frontend queue

Write-Host "==> [2/4] Ensuring backend .env & APP_KEY..." -ForegroundColor Cyan
docker compose exec -T backend php -r "if (!file_exists('.env')) copy('.env.example', '.env');"
docker compose exec -T backend sh -lc "grep -q '^APP_KEY=base64:' .env || php artisan key:generate --force"

Write-Host "==> [3/4] Running Full PHPUnit (incl. E2E Flow) + Vitest + Vite Build..." -ForegroundColor Cyan
powershell -ExecutionPolicy Bypass -File .\scripts\test.ps1

Write-Host "==> [4/4] Re-seeding idempotent demo data..." -ForegroundColor Cyan
docker compose exec -T backend php artisan db:seed --force

Write-Host ""
Write-Host "PURI BALI PMS LITE - WAVE 6 PRE-DEPLOYMENT POLISH & HARDENING COMPLETE!" -ForegroundColor Green
Write-Host "App URL: http://localhost:5173/login (6 Demo Roles + Direct Booking Link)"
