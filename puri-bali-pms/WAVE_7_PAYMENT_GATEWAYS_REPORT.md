# PURI BALI PMS LITE — WAVE 7 DEDICATED XENDIT & FLYWIRE PAYMENT HUB REPORT

## 1. Ringkasan
Wave 7 menghadirkan halaman dan orkestrasi khusus **Xendit & Flywire Payment Hub** (`/payment-gateways`) serta integrasi checkout Xendit/Flywire langsung di **Direct Booking Engine** (`/booking-engine`).

## 2. Komponen yang Ditambahkan
1. **Dedicated Payment Hub (`PaymentHubController` + `PaymentGatewaysView.vue`):**
   - Kartu status koneksi & volume transaksi **Xendit** (Domestik IDR: QRIS, Virtual Account, Kartu, E-Wallet) dan **Flywire** (Cross-Border: USD, AUD, EUR, SGD, GBP).
   - Generator Payment Link langsung dari Hub, tombol **Simulate Paid Webhook**, tombol **Refund** gateway, dan **Live Webhook Event Log** (`payment_webhook_events`) yang menampilkan status verifikasi signature (`verified` vs `rejected`).
2. **Full Dual-Mode (`simulator | sandbox`) untuk Xendit & Flywire (`PaymentGatewayService`):**
   - Mendukung panggilan HTTP nyata ke Xendit v2 Invoices API dan Flywire Checkout Sessions API saat `PMS_GATEWAY_MODE=sandbox` dan API key diisi di `.env`, sambil tetap deterministik di mode `simulator` lokal.
3. **Direct Booking Engine Checkout (`BookingEngineController` + `DirectBookingView.vue`):**
   - Tamu kini dapat memilih **Pay Now via Xendit (IDR)**, **Pay Now via Flywire (USD)**, atau **Pay at Property** saat reservasi publik; link pembayaran langsung dibuat dan ditampilkan pada konfirmasi booking.
4. **Automated Tests:**
   - PHPUnit: `PaymentGatewaysHubTest` (Direct Booking Flywire USD -> HMAC-SHA256 webhook + replay idempotency -> Payment Hub overview -> Gateway Refund). Total **26 test PHPUnit**.
   - Vitest: `PaymentGatewaysView.spec.js`. Total **10 test Vitest**.

## 3. Audit QC Statis (Sandbox)
- Validasi JSON, `node --check` seluruh `.js`, tag & kurung kurawal seluruh `.php`, dan pure-ASCII `scripts/wave7-gateways.ps1`: **LOLOS**.
- Pengujian runtime Docker, PHPUnit, Vitest, dan Vite build dijalankan lokal lewat `.\scripts\wave7-gateways.ps1`.
