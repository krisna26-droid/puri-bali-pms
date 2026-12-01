# Puri Bali PMS Lite — Wave 0 Foundation

**Puri Bali PMS Lite** is an independently engineered hospitality Property Management System built on the locked **Blueprint v1.1** baseline. This repository delivers **Wave 0: Project Foundation & Infrastructure**—a complete, Docker-first modular monolith ready for Waves 1–5 operational module development.

## Locked Wave 0 Technology Stack
- **Backend:** Laravel 12 (`^12.0`) on PHP 8.3-FPM (Alpine) + Nginx 1.27
- **Frontend:** Vue 3 (`^3.5`) + Vite 6 + Vue Router 4 + Pinia 3 + Vitest 3
- **Database:** MySQL 8.4 (`InnoDB`, `utf8mb4_unicode_ci`, strict SQL mode, UTC)
- **Cache & Queue:** Redis 7 (`phpredis`, AOF persistence, password-protected)
- **Local Runtime:** Docker & Docker Compose (zero host PHP/Node/MySQL/Redis installation required)

## Quick Start (Windows PowerShell)
```powershell
Copy-Item .env.example .env
.\scripts\start.ps1
.\scripts\health.ps1
.\scripts\test.ps1
```

## Service Endpoints
| Service | URL | Exposure |
| :--- | :--- | :--- |
| **Vue 3 Application Shell** | `http://localhost:5173` | Host Exposed |
| **Laravel API Gateway** | `http://localhost:8000` | Host Exposed |
| **App Liveness Probe** | `http://localhost:8000/api/v1/health/live` | Host Exposed |
| **Infra Readiness Probe** | `http://localhost:8000/api/v1/health/ready` | Host Exposed |
| **MySQL 8.4 & Redis 7** | Internal Docker network (`pms_internal`) only | **Not Exposed on Host** |

## Documentation Index
1. [INSTALLATION.md](INSTALLATION.md) — Step-by-step Windows PowerShell setup & Docker startup
2. [DEVELOPMENT.md](DEVELOPMENT.md) — Daily dev workflow, Artisan/npm commands, modular conventions
3. [ARCHITECTURE.md](ARCHITECTURE.md) — Modular monolith structure, Blueprint v1.1 MySQL 8.4 adaptations & security baseline
4. [TESTING.md](TESTING.md) — Backend PHPUnit, Frontend Vitest, and Vite build verification
5. [TROUBLESHOOTING.md](TROUBLESHOOTING.md) — Common Windows Docker Desktop, port, and permission fixes
6. [WAVE_0_ACCEPTANCE_CHECKLIST.md](WAVE_0_ACCEPTANCE_CHECKLIST.md) — Sign-off criteria before starting Wave 1
7. [WAVE_0_IMPLEMENTATION_REPORT.md](WAVE_0_IMPLEMENTATION_REPORT.md) — Complete delivery & verification report
