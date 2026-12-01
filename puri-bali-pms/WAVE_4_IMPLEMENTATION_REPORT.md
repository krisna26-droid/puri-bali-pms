# PURI BALI PMS LITE — WAVE 4 IMPLEMENTATION REPORT

## 1. Ringkasan Eksekusi
Wave 4 mengimplementasikan seluruh modul inti **Finance & Audit** (`M11`–`M16`) di atas baseline Wave 0–3 pada stack Laravel 12, Vue 3, MySQL 8.4 (InnoDB), dan Redis 7.

## 2. Komponen yang Diimplementasikan
1. **Database Schema (9 Tabel MySQL 8.4 Baru):**
   - `folios`, `folio_items` (unique `source_reference` untuk idempotensi posting Night Audit), `cashier_shifts`, `payments`, `payment_webhook_events` (unique `(provider, event_id)`), `refund_approval_requests`, `ar_accounts`, `ar_invoices`, `night_audit_runs` (unique `(property_id, business_date)`).
2. **M11 Multi-Folio & Bali Tax Engine:**
   - Posting biaya kamar/F&B/Spa/Minibar dengan kalkulasi otomatis `10% Service + 11% PB1` compounded via `TaxQuoteService` logic, transfer item antar-folio atomik, dan void item wajib `reason` + tercatat di `audit_logs`.
3. **M12 Payment Orchestration (Xendit & Flywire):**
   - Adapter `Xendit` (IDR QRIS/VA/Card) dan `Flywire` (Cross-border FX conversion) + endpoint webhook publik (`/api/v1/webhooks/xendit`, `/api/v1/webhooks/flywire`) dengan verifikasi token/HMAC dan idempotensi `event_id`.
4. **M13 Segregation of Duties (SoD `BR-047`):**
   - Pengajuan refund/adjustment mewajibkan `approved_by !== requested_by` (pelanggaran langsung diblokir `403 SOD_VIOLATION`).
5. **M14 Cashier Shifts & Direct Bill AR:**
   - Buka/tutup shift kasir dengan perhitungan `expected_cash` vs `actual_cash` (`variance`), serta transfer saldo folio ke akun korporat `ar_accounts` / `ar_invoices`.
6. **M15 Idempotent Night Audit:**
   - Pre-audit blocker check (pending arrivals/departures), posting otomatis biaya kamar+pajak harian tanpa duplikasi, dan rollover `properties.current_business_date` secara atomik.
7. **M16 18 Reports & SHA-256 Audit Trail Verifier:**
   - Katalog 18 laporan operasional/keuangan (`RPT-01` s/d `RPT-18`) dengan ekspor CSV langsung, plus verifikator rantai hash `SHA-256` pada `audit_logs`.

## 3. Hasil Audit QC Statis (Sandbox)
- JSON validation (`composer.json`, `package.json`): **LOLOS**.
- Node syntax check (`node --check` pada seluruh file `.js`): **LOLOS**.
- PHP syntax & brace balance check (seluruh file `.php`): **LOLOS**.
- *Catatan:* Pengujian runtime Docker, migrasi MySQL 8.4, PHPUnit, Vitest, dan Vite build dijalankan di mesin lokal melalui `.\scripts\wave4-upgrade.ps1`.
