# Testing Guide (Wave 0)

## Automated Test Suites Included
### Backend (PHPUnit 11 / Laravel 12)
1. `tests/Feature/ApplicationStartupTest.php` — Verifies Laravel bootstrap, root envelope, security headers, correlation IDs, and 10 scaffolded modules.
2. `tests/Feature/HealthEndpointTest.php` — Verifies `/api/v1/health/live` (app liveness) and `/api/v1/health/ready` (MySQL 8.4 + Redis readiness).
3. `tests/Feature/InfrastructureConnectivityTest.php` — Verifies MySQL 8.4 InnoDB engine, `utf8mb4` charset, migrations table, and Redis cache roundtrip.
4. `tests/Feature/ApiResponseConventionTest.php` — Verifies standardized 404 error envelope and client `X-Correlation-ID` propagation.
5. `tests/Unit/SensitiveLogSanitizerTest.php` — Verifies recursive redaction of passwords, webhook tokens, encrypted IDs, and card numbers.

### Frontend (Vitest 3 + Vue Test Utils + Vite Build)
1. `src/__tests__/apiClient.spec.js` — Verifies API envelope unwrapping and normalized `ApiError` handling.
2. `src/__tests__/AppShell.spec.js` — Verifies PMS branding, Blueprint v1.1 badges, and 11 navigation items (1 Foundation + 10 Planned Modules).
3. `src/__tests__/SystemFoundationView.spec.js` — Verifies live diagnostics rendering for MySQL 8.4, InnoDB, and Redis `PONG`.

## Execution Commands (Windows PowerShell)
Run all tests + production build in one command:
```powershell
.\scripts\test.ps1
```
Or run individually:
```powershell
docker compose exec -T backend php artisan test
docker compose exec -T frontend npm run test
docker compose exec -T frontend npm run build
```
