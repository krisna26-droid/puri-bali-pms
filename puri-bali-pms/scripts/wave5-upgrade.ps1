$ErrorActionPreference = "Stop"

Write-Host "==> [1/4] Ensuring Docker Compose containers are up..." -ForegroundColor Cyan
docker compose up -d --build --force-recreate backend nginx frontend queue

Write-Host "==> [1b/4] Ensuring backend .env & APP_KEY are present..." -ForegroundColor Cyan
docker compose exec -T backend php -r "if (!file_exists('.env')) copy('.env.example', '.env');"
docker compose exec -T backend sh -lc "grep -q '^APP_KEY=base64:' .env || php artisan key:generate --force"

Write-Host "==> [2/4] Running Wave 5 MySQL 8.4 migrations..." -ForegroundColor Cyan
docker compose exec -T backend php artisan migrate --force

Write-Host "==> [3/4] Running Full Wave 0-5 PHPUnit + Vitest + Vite Build Suite..." -ForegroundColor Cyan
powershell -ExecutionPolicy Bypass -File .\scripts\test.ps1

Write-Host "==> [4/4] Re-seeding idempotent demo data (Waves 1-5)..." -ForegroundColor Cyan
docker compose exec -T backend php artisan db:seed --force

Write-Host ""
Write-Host "PURI BALI PMS LITE - WAVE 5 (ALL MODULES M01-M18) COMPLETE!" -ForegroundColor Green
Write-Host "Open http://localhost:5173/booking-engine (Public Direct Booking, Promo: BALI15)"
Write-Host "Open http://localhost:5173/channel-manager (Login: manager@puribali.local / PuriBali2026!)"

