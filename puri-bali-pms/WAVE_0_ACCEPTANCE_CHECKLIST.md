# Wave 0 Acceptance Checklist

Mark each item `[x]` after running locally on Windows + Docker Desktop:

- [ ] ZIP extracted cleanly into `puri-bali-pms` workspace with zero extra nesting.
- [ ] `.env`, `backend\.env`, and `frontend\.env` created from `.env.example`.
- [ ] `.\scripts\start.ps1` builds and starts all 6 containers (`mysql`, `redis`, `backend`, `nginx`, `queue`, `frontend`) with `healthy` status.
- [ ] `mysql` and `redis` are isolated on `pms_internal` with no host ports exposed.
- [ ] `GET http://localhost:8000/api/v1/health/live` returns HTTP `200` with `status: "up"` and `X-Correlation-ID`.
- [ ] `GET http://localhost:8000/api/v1/health/ready` returns HTTP `200` with MySQL `8.4` (`InnoDB`, `utf8mb4`) and Redis `PONG`.
- [ ] `http://localhost:5173` loads the responsive Puri Bali PMS Lite Vue 3 shell and displays live diagnostics.
- [ ] `.\scripts\test.ps1` passes 100% of Laravel PHPUnit tests, Vue Vitest tests, and `vite build`.
- [ ] All 10 future module directories exist under `backend/app/Modules/` with zero premature Wave 1+ business logic.
- [ ] Ready to sign off Wave 0 and begin **Wave 1** (Identity, Property, Inventory, Rates, Guest).
