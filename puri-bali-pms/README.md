# Puri Bali PMS Lite








**Puri Bali PMS Lite** adalah sistem *Property Management System* (PMS) perhotelan bergaya modular monolith yang dirancang khusus untuk hotel butik dan vila independen di Bali, Indonesia, dan Asia Tenggara. Proyek ini dibangun secara independen (*clean-room implementation*) dari fondasi infrastruktur hingga seluruh 18 modul operasional, keuangan, audit, dan distribusi (`M01`–`M18`), lengkap dengan orkestrasi pembayaran **Xendit** (domestik IDR) dan **Flywire** (lintas negara FX).

---

## Sorotan Arsitektur & Kepatuhan Operasional

- **Multi-Property Tenant Isolation (`X-Property-ID`):** Setiap request terautentikasi wajib melewati middleware `pms.property` (`PropertyContext`) sehingga isolasi data antar properti (misalnya *Puri Bali Boutique Hotel Sanur* vs *Puri Bali Ubud Villas*) ditegakkan di lapisan API dan query.
- **Bali Hospitality Compounded Tax Engine:** Kalkulasi pajak efektif berdasarkan tanggal inap (`tax_fee_rules`) dengan urutan standar Bali: **10% Service Charge** diikuti **11% PB1** yang dihitung majemuk (*compounded*) dari `Subtotal + Service`.
- **Zero Room Overlap & Inventory Locking:** Kombinasi `inventory_date_buckets` dengan penguncian baris terurut (`InventoryLockService::withSortedBucketLock`) dan constraint `UNIQUE(property_id, room_id, stay_date)` pada tabel `room_assignment_nights`.
- **4-Gate Front Desk Check-In:** Memvalidasi 4 gerbang secara ketat sebelum check-in: (1) kamar fisik sudah di-assign, (2) status kamar `inspected` (dengan override khusus Manager beralasan audit), (3) dokumen identitas tamu tercatat, dan (4) jaminan pembayaran terverifikasi.
- **Strict Role-Based Data Minimization (`BR-024`):**
  - Role **Housekeeping (`ROL-07`)** hanya menerima DTO papan kamar operasional (tanpa tarif kamar, saldo folio, atau PII tamu).
  - Role **Maintenance (`ROL-08`)** otomatis menyembunyikan field `estimated_cost` pada tiket perawatan.
- **Segregation of Duties (`BR-047`) & Append-Only Audit Trail:** Permintaan refund/adjustment mewajibkan `approved_by !== requested_by`, dan seluruh aksi kritikal dicatat pada `audit_logs` berantai hash **SHA-256** dengan trigger MySQL anti-`UPDATE`/anti-`DELETE`.
- **Dual-Mode Xendit & Flywire Payment Hub:** Mendukung mode `simulator` (deterministik untuk lokal & CI) dan mode `sandbox` (panggilan HTTP nyata ke Xendit v2 Invoices API & Flywire Checkout Sessions API) dengan verifikasi signature webhook dan idempotensi `event_id`.

---

## Technology Stack

| Layer | Teknologi |
|---|---|
| **Backend API** | Laravel 12 (PHP 8.3-fpm-alpine), Laravel Sanctum, RESTful JSON Envelope |
| **Frontend SPA** | Vue 3 (`<script setup>`), Vite 6, Vue Router 4, Pinia 3 |
| **Database** | MySQL 8.4 (InnoDB, `utf8mb4_unicode_ci`, strict SQL mode, UTC) |
| **Cache & Queue** | Redis 7 (`phpredis`) + Laravel Queue Worker |
| **Web Gateway** | Nginx 1.27 Alpine (isolasi jaringan internal `pms_internal` untuk MySQL & Redis) |
| **Testing** | PHPUnit 11 (26 feature/unit tests, 250 assertions) & Vitest 3 (10 tests) |
| **Local Runtime** | Docker Compose (6 container, tanpa perlu instal PHP/Node/MySQL di host) |

---

## Cakupan Modul (`M01`–`M18`)

| Wave | Modul | Fitur Utama |
|---|---|---|
| **Wave 0** | Foundation & Infra | Docker Compose 6 service, Health Checks (`/health/live`, `/health/ready`), Correlation ID, Sensitive Log Sanitizer, Vue 3 App Shell |
| **Wave 1** | `M01`, `M02`, `M04`, `M05`, `M08` | Multi-Property & Tax Rules, Sanctum Auth & RBAC Matrix, `inventory_date_buckets` & Room Blocks, Deterministic Tax Quote, Guest Directory, PII Masking/Reveal & Survivorship Merge |
| **Wave 2** | `M03`, `M06`, `M07` | Operational Dashboard & Notifications, 14-Day Interactive Tape Chart, Reservations & Anti-Overlap Nights, Front Desk Hub (4-Gate Check-In, Walk-In, Room Move, Check-Out, Rush Pin) |
| **Wave 3** | `M09`, `M10` | Mobile-First Housekeeping Board (6-state confirmation, optimistic version `409`, Sleeper/Skipper/DND discrepancy alerts), Maintenance Tickets, OOS/OOO Restrictions (Occupied Hard-Block & Forced Dirty Release) |
| **Wave 4** | `M11`–`M16` | Multi-Folio & Item Transfer/Void, Xendit & Flywire Webhooks, SoD Approval Queue, Cashier Shifts (X/Z Reconciliation), Direct Bill AR Corporate Accounts, Idempotent Night Audit & Business Date Rollover, 18 Operational/Financial Reports (CSV Export) & SHA-256 Audit Chain Verifier |
| **Wave 5** | `M17`, `M18` | Public Direct Booking Engine Lite (kode promo `BALI15` & `SANUR250K`, reservasi atomik), Channel Manager Lite (`Booking.com` & `Agoda`, Push 14-Day ARI, Signed Idempotent Inbound OTA Webhooks) |
| **Wave 6** | Pre-Deployment Hardening | Global Toast Notifications, Printable Bali Tax Invoice Modal (`@media print`), 6-Role Quick Demo Login, API Rate Limiting (`pms-login`, `pms-public-booking`, `pms-webhooks`), End-to-End Hospitality Lifecycle Test |
| **Wave 7** | Payment Hub (`M12`+) | Dedicated **Xendit & Flywire Payment Hub** (`/payment-gateways`), Live Webhook Event Inspector, Gateway Refunds, Dual-Mode Flywire & Xendit Sandbox Adapters, Direct Booking Xendit/Flywire Checkout |

---

## Struktur Direktori

```text
puri-bali-pms/
├── backend/                     # Laravel 12 Modular Monolith API
│   ├── app/
│   │   ├── Core/                # AuditLogger (SHA-256), PropertyContext, ApiResponse, Middleware
│   │   ├── Health/              # Liveness, Readiness & System Diagnostics
│   │   └── Modules/             # Finance, FrontDesk, Guest, Housekeeping, Identity,
│   │                            # Integrations, Inventory, NightAudit, Property, Reservation
│   ├── database/
│   │   ├── migrations/          # Skema penuh MySQL 8.4 (InnoDB + Triggers + Check Constraints)
│   │   └── seeders/             # Wave1DemoSeeder s/d Wave5DemoSeeder (Idempoten)
│   ├── routes/api.php           # Seluruh endpoint v1 + public booking + signed webhooks
│   └── tests/                   # 26 PHPUnit Feature & Unit Test Suites (incl. E2E Flow)
├── frontend/                    # Vue 3 + Vite 6 + Pinia 3 SPA
│   ├── src/
│   │   ├── components/          # StatusBadge, ErrorBanner, ToastHost
│   │   ├── layouts/             # AppShell (Sidebar RBAC + Property Switcher)
│   │   ├── router/              # Route publik & terproteksi
│   │   ├── services/            # apiClient, pmsService, healthService
│   │   ├── stores/              # authStore, toastStore
│   │   ├── views/               # 15+ halaman operasional (Dashboard s/d Payment Hub)
│   │   └── __tests__/           # 10 Vitest Component & Client Tests
├── infrastructure/docker/       # Dockerfile & config Nginx, PHP-FPM, MySQL 8.4, Redis, Frontend
├── scripts/                     # Skrip otomasi PowerShell (test.ps1, wave*-upgrade.ps1)
└── docker-compose.yml           # Orkestrasi 6 service lokal
```

---

## Menjalankan Secara Lokal (Quick Start)

### Prasyarat
- **Docker Desktop** (tidak perlu menginstal PHP, Composer, Node.js, MySQL, atau Redis di mesin lokal).

### 1. Clone & Jalankan Container

```bash
git clone https://github.com/<username>/puri-bali-pms.git
cd puri-bali-pms
docker compose up -d --build
```

### 2. Siapkan `.env`, Migrasi, & Data Demo

```bash
docker compose exec -T backend php -r "if (!file_exists('.env')) copy('.env.example', '.env');"
docker compose exec -T backend sh -lc "grep -q '^APP_KEY=base64:' .env || php artisan key:generate --force"
docker compose exec -T backend php artisan migrate --force
docker compose exec -T backend php artisan db:seed --force
```

> **Pengguna Windows PowerShell:** Kamu bisa langsung menjalankan satu perintah:
> ```powershell
> powershell -ExecutionPolicy Bypass -File .\scripts\wave7-gateways.ps1
> ```

### 3. Akses Aplikasi

- **Frontend SPA:** `http://localhost:5173/login`
- **Direct Booking Engine (Publik):** `http://localhost:5173/booking-engine` (Kode properti: `PBH-SANUR`, Promo: `BALI15` atau `SANUR250K`)
- **Backend API Gateway:** `http://localhost:8000/api/v1/health/ready`

---

## Akun Demo (`Password: PuriBali2026!`)

| Email | Role | Fokus Pengujian |
|---|---|---|
| `admin@puribali.local` | Super Admin (`ROL-01`) | Multi-property switcher (Sanur & Ubud), Staff & RBAC Matrix |
| `manager@puribali.local` | Property Manager (`ROL-03`) | SoD Approval (`BR-047`), OOO Restrictions, Night Audit, 18 Reports, Audit Chain, Channel Manager |
| `frontdesk@puribali.local` | Front Desk (`ROL-04`) | Tape Chart, 4-Gate Check-In, Walk-In, Room Move, Check-Out, Rush Pin |
| `housekeeping@puribali.local` | Housekeeping (`ROL-07`) | Mobile 6-State Board, Optimistic Lock `409`, Data Minimization (`BR-024`) |
| `maintenance@puribali.local` | Maintenance (`ROL-08`) | Tiket Perawatan (tanpa `estimated_cost`), OOS Warning |
| `finance@puribali.local` | Finance / Cashier (`ROL-05`) | Multi-Folio, Print Bali Tax Invoice, **Xendit & Flywire Hub**, Cashier Shifts, Direct Bill AR |

---

## Konfigurasi Xendit & Flywire (`backend/.env`)

Secara bawaan aplikasi berjalan pada mode `simulator` sehingga semua fitur checkout dan webhook dapat diuji secara lokal tanpa kredensial eksternal. Untuk mengaktifkan mode sandbox nyata:

```env
PMS_GATEWAY_MODE=sandbox

# Xendit (Domestic IDR — QRIS, VA, Card, E-Wallet)
XENDIT_SECRET_KEY=xnd_development_...
XENDIT_CALLBACK_TOKEN=your_xendit_callback_token

# Flywire (Cross-Border — USD, AUD, EUR, SGD, GBP)
FLYWIRE_API_KEY=your_flywire_sandbox_api_key
FLYWIRE_WEBHOOK_SECRET=your_flywire_webhook_secret
```

Endpoint webhook publik:
- `POST /api/v1/webhooks/xendit` (header `x-callback-token`)
- `POST /api/v1/webhooks/flywire` (header `x-flywire-signature` HMAC-SHA256)

---

## Pengujian Otomatis

Jalankan seluruh rangkaian tes backend, frontend, dan verifikasi build produksi:

```powershell
# Windows PowerShell
powershell -ExecutionPolicy Bypass -File .\scripts\test.ps1
docker compose exec -T backend php artisan db:seed --force
```

Atau jalankan masing-masing secara manual:

```bash
# Laravel PHPUnit (26 tests, 250 assertions)
docker compose exec -T backend php artisan test

# Vue 3 Vitest (10 tests) & Vite Production Build
docker compose exec -T frontend npm test
docker compose exec -T frontend npm run build
```

---

## Lisensi & Catatan

Proyek ini dikembangkan secara independen sebagai sistem PMS perhotelan modular untuk keperluan pembelajaran, portofolio rekayasa perangkat lunak, dan fondasi sistem hotel independen. Tidak mengandung kode sumber, aset, maupun merek dagang milik pihak ketiga.
