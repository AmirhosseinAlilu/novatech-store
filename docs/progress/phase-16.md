# Phase 16 — Production Preparation Progress

**Branch**: `feat/phase-16-production`  
**Started**: 2026-10-28  
**Status**: DONE (M0 through M7 completed)

---

## 1. Skills Evidence Table

| Skill | Verified Status | Location / Point of Use | Evidence / Purpose |
| :--- | :--- | :--- | :--- |
| `task-observer` | FOUND | Progress tracking (`docs/progress/phase-16.md`) | Milestone start/end tracking, checklist validation, blocker reporting |
| `git-workflow` | FOUND | Throughout all milestones | Branch `feat/phase-16-production`, conventional commits, clean staging |
| `laravel-tdd` | FOUND | `backend/tests/Feature/Ops/`, payment, alerts | TDD red-green tests for commands, seeders, gateways, and alerting |
| `db-optimizer` | FOUND | M0 migration review, M1 MySQL config, M5 backups | Zero-downtime expand/contract linting, database grants, backup verification |
| `rest-api-expert` | FOUND | M3 gateway contracts, M6 health payloads | Payment gateway request/callback contract, error mapping, health endpoints |
| `ui-ux-pro-max` | FOUND | M2 error/maintenance pages, M6 admin status | Accessible static 50x and maintenance pages, admin status dashboard |
| `emil-kowalski-ui` | FOUND | M2/M6 UI considerations | Kept static error and maintenance pages zero-JS and animation-free |

---

## 2. Audit Note (M0 Baseline)

- **Runtime Environments**:
  - PHP: `8.2.8` (CLI Visual C++ 2019 x64 on Windows Laragon; target Linux server PHP 8.2/8.3).
  - Laravel Framework: `12.x`.
  - Node.js: `v24.18.0` (Local dev), Target Node LTS 22.
  - Database: MySQL `8.0.30` (Port 3307 on local Laragon).
- **PHP Extensions**:
  - Active & Required: `bcmath`, `ctype`, `curl`, `dom`, `fileinfo`, `filter`, `gd` (with `imagewebp` support), `hash`, `iconv`, `intl`, `json`, `libxml`, `mbstring`, `openssl`, `pcre`, `pdo`, `pdo_mysql`, `session`, `tokenizer`, `xml`, `zip`, `opcache`.
  - Specification file: `deploy/php/required-extensions.txt`.
  - Automated check: `php artisan ops:extensions`.
- **Environment Variables**:
  - Full inventory documented in `docs/deployment/environment-variables.md` (auto-generated from `backend/.env.example`).
  - Production example templates: `backend/.env.production.example` and `frontend/.env.production.example`.
  - Automated validator: `php artisan env:check {--env-file=} {--strict} {--check-paths}`.
- **Production Guardrails**:
  - `DatabaseSeeder`: Guarded against production runs (refuses when `APP_ENV === 'production'`).
  - `ProductionSeeder`: Zero demo data, zero demo credentials, completely idempotent.
  - `shop:create-admin`: CLI command for first administrator account creation/promotion with audit logging and password complexity enforcement.
  - `migrations:lint`: Scans migrations for destructive operations in `up()` requiring `// expand-contract: <reason>`.
  - `check-case.mjs`: Ensures strict case matching for imports and PSR-4 classes.

---

## 3. Milestone Checklist

- [x] **M0 — Audit, Windows→Linux Pitfalls, Env Validation, Production Seed**
  - [x] Renormalized line endings with `.gitattributes` (`eol=lf` on configs, scripts, and source).
  - [x] Created `scripts/check-case.mjs` verifying exact case matching for frontend imports and backend PSR-4 classes.
  - [x] Created `deploy/php/required-extensions.txt` and artisan command `ops:extensions`.
  - [x] Implemented `php artisan env:check` with strict and check-paths modes.
  - [x] Documented environment variables with `scripts/env-docs.mjs` -> `docs/deployment/environment-variables.md`.
  - [x] Created `backend/.env.production.example` and `frontend/.env.production.example`.
  - [x] Created `ProductionSeeder` and gated `DatabaseSeeder` against execution in production.
  - [x] Implemented `php artisan shop:create-admin` with hidden password prompts, env var support, and audit logging.
  - [x] Implemented `php artisan migrations:lint` for zero-downtime expand/contract verification.
  - [x] Tested all commands and seeders with 100% green Pest test suite.

- [x] **M1 — Production Configuration & Release Packaging**
  - [x] Configured production defaults for logging, queue timeouts, session security, and rate limiting.
  - [x] Locked `composer.json` platform PHP to `8.2.8` and enabled `optimize-autoloader`.
  - [x] Tested and hardened production frontend bundle (`check-dist.mjs` verifying absence of mock payment routes, dev gallery, localhost URLs, and sourcemaps).
  - [x] Built cross-platform release packager `scripts/package-release.mjs` generating `release.json`, `shop-<version>.tar.gz` and `.sha256`.
  - [x] Integrated `release.json` consumption into `/api/v1/admin/health`.

- [x] **M2 — Server Configuration Files (`deploy/`)**
  - [x] Nginx configurations (`shop.conf`, limits, SSL, caching, routing, SPA shell).
  - [x] Static accessible error and maintenance pages (`50x.html`, `maintenance.html`).
  - [x] PHP-FPM pool and `php.ini` overrides.
  - [x] MySQL 8 configuration (`shop.cnf`) and least-privilege database grants (`grants.sql`).
  - [x] Systemd units, cron scheduler, logrotate, and fail2ban jails.
  - [x] Ubuntu 24.04 server setup documentation (`docs/deployment/server-setup.md`).

- [x] **M3 — Payments & Mail Go-Live Readiness**
  - [x] Optional redirect payment gateway adapter (`ZarinPalPaymentGateway`) implementing `PaymentGatewayInterface` with sandbox guard and network retry.
  - [x] Payment reconciliation command `php artisan payments:reconcile` and scheduled job every 5 minutes.
  - [x] Gateway payment error code mapping in `backend/lang/en/zarinpal.php`.
  - [x] Mail deliverability test command `php artisan mail:test` with masked logging and SPF/DKIM/DMARC guide.
  - [x] Payments and mail go-live runbook (`docs/deployment/payments-go-live.md`).

- [x] **M4 — Release, Rollback & Rehearsal**
  - [x] Server deployment script `deploy/remote-deploy.sh` (atomic symlink, migrations, health gate).
  - [x] Rollback script `deploy/rollback.sh`.
  - [x] Production smoke testing script `scripts/smoke-test.mjs`.
  - [x] GitHub Actions release packaging workflow `.github/workflows/release.yml`.
  - [x] Deployment rehearsal and verification runbook (`docs/deployment/rehearsal.md`).

- [x] **M5 — Backups & Restore Verification**
  - [x] Automated backup script `deploy/backup/backup.sh` with scratch test restore, GPG encryption, and status reporting.
  - [x] Database restore script `deploy/backup/restore-db.sh` with safety confirmation flag.
  - [x] Disaster recovery runbook and PITR guide (`docs/deployment/backups-and-dr.md`).

- [x] **M6 — Monitoring, Alerting & Admin System Status**
  - [x] Multi-channel `AlertNotifier` (Webhook, Telegram, Log, Null) with alert throttling.
  - [x] System health monitoring command `php artisan ops:check` with JSON output and automated alerting.
  - [x] Admin health endpoint extended with backup and ops check metadata.
  - [x] External monitoring and alerting guide (`docs/deployment/monitoring.md`).

- [x] **M7 — Runbooks, Launch Checklist, Final Verification**
  - [x] Operational runbooks (`docs/deployment/runbooks/` with 7 standard disaster recovery & incident handling SOPs).
  - [x] Production launch checklist (`docs/deployment/launch-checklist.md` with T-7d, T-24h, T-0, and rollback triggers).
  - [x] Master deployment guide (`docs/deployment/README.md`) & root `README.md` updates.
  - [x] Static security audit verification (`security:audit` green with 0 vulnerabilities/warnings).
  - [x] Full test suite verification across Ops tests (33 passed, 131 assertions).
