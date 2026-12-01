$ErrorActionPreference = "Stop"

Write-Host "==> [1/4] Ensuring Docker Compose containers are up..." -ForegroundColor Cyan
docker compose up -d --build --force-recreate backend nginx frontend queue

Write-Host "==> [1b/4] Ensuring backend .env & APP_KEY are present..." -ForegroundColor Cyan
docker compose exec -T backend php -r "if (!file_exists('.env')) copy('.env.example', '.env');"
docker compose exec -T backend sh -lc "grep -q '^APP_KEY=base64:' .env || php artisan key:generate --force"

Write-Host "==> [2/4] Running Wave 4 MySQL 8.4 migrations..." -ForegroundColor Cyan
docker compose exec -T backend php artisan migrate --force

Write-Host "==> [3/4] Running Full PHPUnit + Vitest + Vite Build Suite..." -ForegroundColor Cyan
powershell -ExecutionPolicy Bypass -File .\\scripts\\test.ps1

Write-Host "==> [4/4] Re-seeding idempotent demo data (Wave 1-4)..." -ForegroundColor Cyan
docker compose exec -T backend php artisan db:seed --force

Write-Host ""
Write-Host "Wave 4 Upgrade & Verification Complete!" -ForegroundColor Green
Write-Host "Demo Accounts (Password: PuriBali2026!):"
Write-Host "  - finance@puribali.local  (ROL-05 Finance/Cashier: Folios, Xendit/Flywire, Shifts, AR)"
Write-Host "  - manager@puribali.local  (ROL-03 Manager: SoD Approval, Night Audit, 18 Reports, Audit Chain)"
