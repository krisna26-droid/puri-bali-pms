# Installation Guide (Windows PowerShell + Docker)

## Prerequisites
Only **Docker Desktop for Windows** (with Docker Compose v2 enabled and WSL 2 backend) is required on the host machine. You do **not** need PHP, Composer, Node.js, MySQL, or Redis installed on Windows.

Verify Docker in PowerShell:
```powershell
docker --version
docker compose version
```

## Step 1 — Extract the Wave 0 Package
Extract `PURI_BALI_PMS_LITE_WAVE_0.zip` directly into your workspace folder (for example `C:\projects\puri-bali-pms`):
```powershell
New-Item -ItemType Directory -Force -Path "C:\projects\puri-bali-pms" | Out-Null
Expand-Archive -Path ".\PURI_BALI_PMS_LITE_WAVE_0.zip" -DestinationPath "C:\projects\puri-bali-pms" -Force
Set-Location "C:\projects\puri-bali-pms"
```

## Step 2 — Configure Environment Variables
```powershell
Copy-Item .env.example .env
Copy-Item backend\.env.example backend\.env
Copy-Item frontend\.env.example frontend\.env
```
*(Optional)* Edit `.env` to change `BACKEND_PORT`, `FRONTEND_PORT`, or local passwords. Ensure `MYSQL_PASSWORD` and `REDIS_PASSWORD` match if you customize `backend\.env`.

## Step 3 — Build and Start All Services
Run the single startup script (or `docker compose up -d --build`):
```powershell
.\scripts\start.ps1
```
On first launch, Docker will:
1. Pull `mysql:8.4`, `redis:7-alpine`, and `nginx:1.27-alpine`.
2. Build the PHP 8.3-FPM Laravel container and Node 22 Vite container.
3. Install Composer (`vendor/`) and npm (`node_modules/`) inside named Docker volumes.
4. Generate `APP_KEY` automatically if empty and run Wave 0 infrastructure migrations.

## Step 4 — Verify Health & Connectivity
```powershell
.\scripts\health.ps1
```
Expected result:
- `/api/v1/health/live` returns HTTP `200` with `"status": "up"`.
- `/api/v1/health/ready` returns HTTP `200` with `"overall_status": "ready"`, MySQL `8.4` (`InnoDB`, `utf8mb4`), and Redis `PONG`.
- Open `http://localhost:5173` in your browser to see the live Wave 0 Puri Bali PMS Lite shell.

## Step 5 — Stop Services
```powershell
.\scripts\stop.ps1
# To reset MySQL & Redis volumes completely:
.\scripts\stop.ps1 -PurgeVolumes
```
