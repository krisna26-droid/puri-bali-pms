# Troubleshooting Guide (Windows + Docker Desktop)

1. **PowerShell blocks `.\scripts\start.ps1` ("running scripts is disabled"):**
   Run with bypass for the current session:
   ```powershell
   powershell -ExecutionPolicy Bypass -File .\scripts\start.ps1
   ```
2. **Port `8000` or `5173` already in use:**
   Edit `.env` and change `BACKEND_PORT=8080` or `FRONTEND_PORT=5174`, update `CORS_ALLOWED_ORIGINS` accordingly, then run `docker compose up -d`.
3. **First boot takes 2–4 minutes:**
   Normal on first run—Docker builds PHP extensions (`pdo_mysql`, `redis`, `intl`, `bcmath`) and installs Composer + npm packages into named volumes. Subsequent boots take `< 10` seconds.
4. **`/api/v1/health/ready` returns HTTP `503` immediately after `up`:**
   MySQL 8.4 initializes its data directory on first boot (~20–30s). Wait a few seconds and re-run `.\scripts\health.ps1` or inspect `docker compose logs mysql backend`.
5. **Line ending issues (`CRLF`) on entrypoint `.sh` scripts:**
   All `.sh` files in this ZIP are saved with Unix `LF` line endings. If Git converts them on Windows, ensure `git config core.autocrlf input` and rebuild (`docker compose build --no-cache backend frontend`).
6. **Resetting clean volumes:**
   ```powershell
   .\scripts\stop.ps1 -PurgeVolumes
   .\scripts\start.ps1
   ```
