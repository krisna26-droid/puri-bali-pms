$ErrorActionPreference = "Stop"

Write-Host "==> [1/4] Rebuilding & refreshing Docker containers..." -ForegroundColor Cyan
docker compose up -d --build --force-recreate backend nginx frontend queue

Write-Host "==> [2/4] Ensuring backend .env & APP_KEY..." -ForegroundColor Cyan
docker compose exec -T backend php -r "if (!file_exists('.env')) copy('.env.example', '.env');"
docker compose exec -T backend sh -lc "grep -q '^APP_KEY=base64:' .env || php artisan key:generate --force"

Write-Host "==> [3/4] Running Full PHPUnit (26 tests) + Vitest (10 tests) + Vite Build..." -ForegroundColor Cyan
powershell -ExecutionPolicy Bypass -File .\scripts\test.ps1

Write-Host "==> [4/4] Re-seeding idempotent demo data..." -ForegroundColor Cyan
docker compose exec -T backend php artisan db:seed --force

Write-Host ""
Write-Host "PURI BALI PMS LITE - WAVE 7 XENDIT & FLYWIRE PAYMENT HUB COMPLETE!" -ForegroundColor Green
Write-Host "Open http://localhost:5173/payment-gateways (Login: finance@puribali.local / PuriBali2026!)"
Write-Host "Open http://localhost:5173/booking-engine (Direct Booking with Xendit IDR / Flywire USD)"
