# PURI BALI PMS LITE — WAVE 6 PRE-DEPLOYMENT POLISH & HARDENING REPORT

## 1. Fokus Tahap Ini (Tanpa Deployment)
Tahap ini memoles pengalaman pengguna (UX), memperkuat keamanan API, menyediakan mode sandbox pembayaran Xendit/Flywire yang siap dihubungkan, serta menambahkan pengujian lintas-wave (*End-to-End Hospitality Flow*) untuk memastikan kualitas pra-rilis.

## 2. Peningkatan yang Diimplementasikan
1. **UI/UX Refinement (Vue 3):**
   - **Global Toast Notification (`toastStore.js` + `ToastHost.vue`)** terpasang pada `AppShell.vue`.
   - **Printable Bali Tax Invoice Modal** di `FinanceFolioView.vue` lengkap dengan `@media print` untuk mencetak atau menyimpan PDF tagihan tamu.
   - **6-Role Quick Demo Login** pada `LoginView.vue` (Super Admin, Manager, Front Desk, Housekeeping, Maintenance, Finance) + tautan langsung ke **Direct Booking Engine** (`/booking-engine`) serta redirect otomatis pasca-login ke `/dashboard`.
   - Membersihkan warning Vue Router `/booking-engine` pada `AppShell.spec.js`.
2. **Backend Security & Gateway Hardening:**
   - **API Rate Limiting** (`pms-login`, `pms-public-booking`, `pms-webhooks`) di `AppServiceProvider.php` dan `routes/api.php`.
   - **Dual-Mode Gateway Adapter (`PMS_GATEWAY_MODE=simulator|sandbox`)** pada `PaymentGatewayService` sehingga siap langsung memanggil Xendit v2 Invoices API begitu `XENDIT_SECRET_KEY` diisi di `.env`, sambil tetap deterministik di mode `simulator` untuk pengembangan lokal.
3. **End-to-End Integration Test (`EndToEndHospitalityFlowTest.php`):**
   - Menguji siklus penuh satu tamu lintas Wave 1–5 dalam 1 skenario: *Direct Booking (`BALI15`) -> Front Desk 4-Gate Check-In -> Post Spa Charge (+10% Service & 11% PB1) -> Xendit Webhook Capture -> Check-Out (Vacant+Dirty) -> Housekeeping Clean + Manager Inspect -> Verifikasi Rantai Hash SHA-256 Audit Trail*.

## 3. Hasil Audit QC Statis (Sandbox)
- Validasi JSON (`composer.json`, `package.json`): **LOLOS**.
- Sintaks JS (`node --check` pada seluruh `.js`): **LOLOS**.
- Tag & kurung kurawal PHP (seluruh `.php`): **LOLOS**; seluruh script PowerShell murni ASCII.
- *Catatan:* Pengujian runtime Docker, PHPUnit (25 test), Vitest (9 test), dan Vite build dijalankan lokal melalui `.\scripts\wave6-polish.ps1`.
