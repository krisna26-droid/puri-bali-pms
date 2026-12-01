# Wave 0 System Architecture & Blueprint v1.1 Adaptation

## 1. Modular Monolith Design
Puri Bali PMS Lite follows **Blueprint v1.1 ADR-001** (Modular Monolith) inside a single Laravel 12 backend paired with a decoupled Vue 3 SPA shell. Ten domain namespaces are pre-scaffolded under `backend/app/Modules/` so Waves 1–5 can be implemented incrementally without microservices overhead.

## 2. Container & Network Topology
- **`pms_internal` (Docker `internal: true` bridge):** Isolates `mysql` (8.4), `redis` (7-alpine), `backend` (PHP 8.3-FPM), and `queue` (Redis worker). Neither MySQL nor Redis exposes host ports by default.
- **`pms_edge` (bridge):** Connects `nginx` (`:8000 -> :80`), `backend`, and `frontend` (`:5173 -> :5173`). Vite proxies `/api/*` directly to `http://nginx:80` inside Docker.

## 3. Blueprint v1.1 Conflict Resolution — PostgreSQL 16 -> MySQL 8.4 (InnoDB)
Blueprint v1.1 originally specified PostgreSQL 16 (`ADR-002`, `ADR-013`, `ADR-016`). Because Wave 0 locks **MySQL 8.4 (InnoDB)**, every Blueprint v1.1 safeguard is preserved via equivalent MySQL 8.4 mechanisms:

| Blueprint v1.1 Safeguard | PostgreSQL 16 Original | MySQL 8.4 (InnoDB) Adaptation |
| :--- | :--- | :--- |
| **Inventory Locking (`A-006`, `BR-002`)** | `SELECT ... FOR UPDATE` + `lock_timeout=3s` | Configured in `my.cnf`: `transaction_isolation = READ-COMMITTED`, `innodb_lock_wait_timeout = 3`, `innodb_rollback_on_timeout = ON`, canonical sorted `SELECT ... FOR UPDATE`. |
| **Room Overlap Prevention (`A-004`, `ADR-013`)** | `btree_gist` `EXCLUDE USING gist` | Enforced in Wave 2 via `room_assignment_nights (property_id, room_id, stay_date)` `UNIQUE` constraint inside an InnoDB transaction (identical DB-level overlap guarantee). |
| **Anti-Self-Approval SoD (`BR-045`, `ADR-010`)** | `CHECK (approved_by <> requested_by)` | Natively enforced in MySQL 8.4 (`CHECK` constraints enforced since MySQL 8.0.16+). |
| **Tamper-Evident Audit Trail (`A-011`, `ADR-016`)** | Append-only trigger + INSERT-only role + SHA-256 chain | Identical pattern in MySQL 8.4: `BEFORE UPDATE`/`BEFORE DELETE` `SIGNAL SQLSTATE '45000'` triggers + `INSERT, SELECT`-only runtime DB user + SHA-256 `prev_hash`/`entry_hash`. |
| **Primary Keys & JSON** | `UUID` / `JSONB` | `CHAR(36)` (UUIDv7 ordered strings for InnoDB index locality) and native MySQL 8.4 `JSON`. |
| **Timestamps & Monetary Precision** | `TIMESTAMPTZ` / `NUMERIC(15,2)` | Server `default-time-zone='+00:00'` (UTC) + `DECIMAL(15,2)` with `STRICT_TRANS_TABLES`. |

## 4. Security Baseline (Wave 0)
- Zero hardcoded production credentials; all secrets loaded from `.env` (`.env` gitignored).
- Security headers (`X-Content-Type-Options: nosniff`, `X-Frame-Options: DENY`, `Referrer-Policy`, `Cache-Control: no-store` on `/api/*`).
- Strict CORS allowlist (`CORS_ALLOWED_ORIGINS=http://localhost:5173`).
- Recursive sensitive-key redaction in JSON logs (`SanitizeSensitiveDataTap`).
- Internal infrastructure (`mysql`, `redis`) isolated on non-routable `pms_internal` Docker network.
