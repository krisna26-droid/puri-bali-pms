# Development Guide (Wave 0 & Future Waves)

## Project Structure
- `backend/` — Laravel 12 REST API modular monolith
  - `app/Core/` — Shared API response envelope, exception renderer, correlation ID & security middleware, log sanitizer
  - `app/Health/` — Application liveness & infrastructure readiness diagnostics
  - `app/Modules/` — 10 prepared module namespaces (`Identity`, `Property`, `Inventory`, `Reservation`, `FrontDesk`, `Guest`, `Housekeeping`, `Finance`, `NightAudit`, `Integrations`)
- `frontend/` — Vue 3 + Vite 6 + Vue Router + Pinia application shell
- `infrastructure/docker/` — Dockerfiles, Nginx, MySQL 8.4 `my.cnf`, Redis 7 `redis.conf`, and entrypoints
- `scripts/` — Windows PowerShell helper scripts (`start.ps1`, `stop.ps1`, `health.ps1`, `test.ps1`)

## Common Windows PowerShell Commands
```powershell
# View live container logs
docker compose logs -f backend nginx queue frontend

# Run Laravel Artisan commands inside the container
docker compose exec backend php artisan migrate:status
docker compose exec backend php artisan pms:diagnose
docker compose exec backend php artisan route:list

# Clear Laravel caches
docker compose exec backend php artisan optimize:clear

# Access MySQL 8.4 CLI inside Docker (without exposing port 3306 on host)
docker compose exec mysql mysql -u pms_user -p puri_bali_pms

# Access Redis CLI inside Docker
docker compose exec redis redis-cli -a pms_local_redis_secret_change_me ping
```

## API & Coding Conventions
1. **Standardized JSON Envelopes:** Every endpoint extends `App\Core\Http\Controllers\ApiController` and returns `ApiResponse::success()` or `ApiResponse::error()` with `X-Correlation-ID`.
2. **Validation:** Every write endpoint uses a FormRequest extending `App\Core\Http\Requests\BaseApiRequest`.
3. **Structured Sanitized Logging:** Use `Log::info()` / `Log::error()` with structured context arrays. `SanitizeSensitiveDataTap` automatically redacts passwords, tokens, encrypted PII, and card keys.
4. **Module Boundaries:** New domain code in Waves 1–5 belongs under `backend/app/Modules/<Domain>/`. Do not place business logic in `app/Core/` or `app/Health/`.
