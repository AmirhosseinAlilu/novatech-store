# NovaTech Store

[![CI Pipeline](https://github.com/AmirhosseinAlilu/novatech-store/actions/workflows/ci.yml/badge.svg)](https://github.com/AmirhosseinAlilu/novatech-store/actions/workflows/ci.yml)
[![Laravel 12](https://img.shields.io/badge/Laravel-12-FF2D20?style=flat-square&logo=laravel&logoColor=white)](https://laravel.com)
[![React 19](https://img.shields.io/badge/React-19-61DAFB?style=flat-square&logo=react&logoColor=000)](https://react.dev)
[![TypeScript](https://img.shields.io/badge/TypeScript-5.9-3178C6?style=flat-square&logo=typescript&logoColor=white)](https://www.typescriptlang.org)
[![License: MIT](https://img.shields.io/badge/License-MIT-green.svg?style=flat-square)](LICENSE)

**Production-grade headless e-commerce platform** featuring a full customer storefront, admin operations portal, variant-centric inventory locking, hybrid Meilisearch catalog search, and an end-to-end RMA return & refund ledger.

This repository is a **modular monolith** combining a Laravel 12 REST API (`backend/`) and a React 19 + TypeScript SPA (`frontend/`).

## Business Value

- **Zero-Oversell Commerce:** Transactional stock reservation (`available = on_hand - reserved`) protects inventory accuracy during concurrent checkouts.
- **Complete Post-Purchase Operations:** Multi-step RMA return wizard, warehouse inspection grading, restock disposition, goodwill refunds, and automated payment reconciliation.
- **Enterprise-Ready Security & Automation:** Sanctum SPA cookies, RBAC admin governance, HMAC-signed outbound webhooks (n8n), and human-in-the-loop AI response drafts.

## Screenshots

| Product Detail & Variant Pricing | Admin Operations Dashboard | Hybrid Search & Circuit Breaker Ops |
| :---: | :---: | :---: |
| ![Product Detail](docs/screenshots/product-detail.png) | ![Admin Dashboard](docs/screenshots/admin-dashboard.png) | ![Hybrid Search Management](docs/screenshots/admin-search.png) |

## Purpose

Sell consumer electronics and accessories with:

- English-first, LTR storefront (`<html lang="en" dir="ltr">`)
- US Dollar (USD) integer cents (`*_cents`) as the currency of record
- Variant-centric catalog (the SKU is the product variant)
- Server-side pricing, stock reservation, coupons, returns (RMA), and authorization

## Architecture

- Style: modular monolith (not microservices)
- Backend: Laravel 12, PHP 8.2+, MySQL 8, Eloquent, REST `/api/v1`, Sanctum (SPA cookies)
- Frontend: React 19, TypeScript, Vite, Tailwind CSS, React Router, TanStack Query, Zustand, Axios, React Hook Form, Zod
- Database: MySQL 8, InnoDB, `utf8mb4`
- Money: integer USD cents (`price_cents`, `amount_cents`) in the database and API; formatted as `$X.XX` in the UI
- Search & Integrations: Hybrid Meilisearch + DB fallback, n8n HMAC webhook automation & human-in-the-loop AI drafts
- Admin: same SPA under `/admin`; RBAC permissions enforced on the API

See `docs/architecture/` and `docs/decisions/`.

## Current state

**Phase 16+ (Production Hardening, International Localization & Portfolio Ready) is complete.**

What is implemented, hardened, and verified:

- Full English LTR storefront and admin panel across Laravel 12 backend and React 19 SPA frontend
- Authentication & Authorization: Sanctum SPA cookies, email & password login, SMS OTP auth, RBAC roles, password reset, rate-limiting
- Catalog & Hybrid Search: categories, brands, variants, attributes, Meilisearch + database fallback search, synonyms & analytics
- Storefront & Merchandising: responsive home, product listing, product detail, cart, wishlist, product comparison, 1-click demo accounts (`VITE_DEMO_MODE=true`)
- Checkout, Orders & Returns: dynamic pricing, coupon engine, atomic inventory reservation, simulated & live payment gateway adapters, order state machine, full RMA return & refund ledger workflow
- Reviews, Q&A, Blog & SEO: moderation workflows, structured data (JSON-LD), blog, RSS feeds, dynamic sitemaps
- Security & Performance: CSP headers, PAN/IBAN manual refund leak guards, n8n HMAC webhook signatures & prompt-injection guards, static audits (`security:audit`, `check:security`), gzipped bundle budgets, orphan image pruning
- Quality & Verification: automated backend Pest suite, frontend Vitest + axe accessibility tests, Playwright E2E journeys, and universal verification runner (`scripts/verify.mjs`)
- Production Operations: Zero-downtime atomic deployment (`deploy/remote-deploy.sh`), automatic rollback (`deploy/rollback.sh`), hardened Nginx & PHP-FPM & MySQL 8 configs, automated daily backup with restore verification & GPG encryption (`deploy/backup/backup.sh`), payment reconciliation (`payments:reconcile`), multi-channel ops alerts (`ops:check`), and runbooks

## Directory structure

```text
novatech-store/      # Repository root
├── backend/          # Laravel 12 application
│   ├── app/
│   │   ├── Actions/          # One write use case each
│   │   ├── Enums/
│   │   ├── Exceptions/       # ApiExceptionRenderer
│   │   ├── Http/
│   │   │   ├── Controllers/
│   │   │   ├── Middleware/
│   │   │   ├── Requests/     # Form Requests
│   │   │   └── Resources/    # API Resources
│   │   ├── Models/
│   │   ├── Policies/
│   │   ├── Providers/
│   │   ├── Services/         # Shared domain logic
│   │   └── Support/          # ApiResponse
│   ├── bootstrap/app.php     # Laravel 12 bootstrap (no Http/Kernel.php)
│   ├── config/
│   ├── database/migrations/
│   ├── routes/api.php        # served under /api, declares the v1 group
│   ├── tests/
│   └── phpunit.xml           # tests run on the mysql "shop_testing" schema
├── frontend/         # React + Vite application
│   ├── src/
│   │   ├── app/        # providers, error boundary
│   │   ├── routes/     # router, guards, paths
│   │   ├── layouts/    # RootLayout, AccountLayout, AdminLayout
│   │   ├── pages/      # thin route components
│   │   ├── features/   # auth, products (contract slice)
│   │   ├── components/ # ui, common, layout
│   │   ├── lib/        # http client, env, formatters
│   │   ├── stores/     # Zustand stores
│   │   ├── hooks/
│   │   ├── types/
│   │   ├── styles/
│   │   └── constants/
│   ├── public/
│   └── tests/
├── docs/
│   ├── architecture/
│   ├── api/
│   └── decisions/
├── .editorconfig
├── .gitignore
├── .nvmrc            # Node 22 LTS for this project
└── README.md
```

`app/Services/` is intentionally empty — the convention is documented in `docs/architecture/backend.md` so later phases have an agreed home. Empty classes are not created to fill a directory.

## Local development requirements

| Tool | Required |
|------|----------|
| PHP | 8.2+ |
| Composer | 2.x |
| MySQL | 8.x |
| Node | **22 LTS** (see `.nvmrc`) |
| npm | 10+ |
| Git | 2.x |

Do not commit `.env`, payment keys, or database passwords.

`backend/.env` is local and ignored by Git. `backend/.env.example` holds placeholders only and is committed.

## Running the backend

Start your local MySQL 8 server and configure `DB_*` credentials in `backend/.env` (adjust `DB_PORT` if your local MySQL server uses a non-default port):

```bash
cd backend

composer install                       # if vendor/ is missing
cp .env.example .env                   # if .env is missing
php artisan key:generate               # if APP_KEY is empty
php artisan migrate                    # development database: shop
php artisan serve                      # http://127.0.0.1:8000
```

Then:

```bash
curl http://127.0.0.1:8000/api/v1/health
# {"success":true,"data":{"status":"ok"},"meta":{},"errors":[]}
```

### Databases

| Schema | Used for | Configured in |
|--------|----------|---------------|
| `shop` | Local development | `backend/.env` |
| `shop_testing` | Automated tests (**wiped on every run**) | `backend/phpunit.xml` |

Both are `utf8mb4` / `utf8mb4_unicode_ci`. Create them once if they are missing:

```sql
CREATE DATABASE `shop`         CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
CREATE DATABASE `shop_testing` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
```

`tests/TestCase.php` refuses to run unless the connection is `mysql`/`shop_testing`, so the test suite cannot destroy development data.

### Tests and formatting

```bash
cd backend
php artisan test          # Pest
vendor/bin/pint           # format
vendor/bin/pint --test    # check only, used in CI later
```

Tests that need a database require a running MySQL; the health-endpoint tests do not.

## Running the frontend

```bash
cd frontend

npm install          # if node_modules/ is missing
cp .env.example .env # if .env is missing — VITE_API_BASE_URL=/api/v1
npm run dev          # http://localhost:5173
```

The dev Vite proxy maps `/api` and `/sanctum` to `http://127.0.0.1:8000`, so the browser sees one origin and Sanctum's cookies work without CORS pain.

### Scripts

```bash
npm run dev        # start the dev server
npm run build      # production build to dist/
npm run preview    # serve the production build locally
npm run typecheck  # TypeScript check
npm run lint       # ESLint
npm run test       # Vitest
npm run check:rtl  # fail on physical-direction classes
```

## API

Base path: **`/api/v1`**. One envelope for every response:

```json
{ "success": true,  "data": {}, "meta": {}, "errors": [] }
{ "success": false, "data": null, "meta": {}, "errors": [ { "code": "NOT_FOUND", "message": "…", "field": null } ] }
```

See [docs/api/overview.md](docs/api/overview.md) for the status codes, error codes, CORS rules, and the authentication architecture.

In development the SPA must be served from `localhost` (not `127.0.0.1`) so it shares a host with the API and the session cookie is sent. Expected frontend origin: `http://localhost:5173`.

## Authentication

Session cookies, not tokens — the storefront is a first-party SPA. Seven endpoints live under `/api/v1/auth`:

| Method | URI | Auth |
|--------|-----|------|
| `POST` | `/api/v1/auth/register` | guest |
| `POST` | `/api/v1/auth/login` | guest |
| `POST` | `/api/v1/auth/forgot-password` | guest |
| `POST` | `/api/v1/auth/reset-password` | guest |
| `POST` | `/api/v1/auth/logout` | session |
| `GET` | `/api/v1/auth/me` | session |
| `PUT` | `/api/v1/auth/password` | session |

The SPA flow is: `GET /sanctum/csrf-cookie` once → send every request with `withCredentials` and echo `XSRF-TOKEN` in `X-XSRF-TOKEN` → `GET /api/v1/auth/me` on boot to find out who is signed in. Re-fetch the CSRF cookie after a logout, because the token rotates. Full request/response examples and every error shape: [docs/api/overview.md](docs/api/overview.md).

`frontend/` is a React 19 + TypeScript SPA communicating with Laravel over Sanctum stateful session cookies.

Three things a new environment needs:

- `FRONTEND_URL` — base of the password-reset link that gets mailed out.
- `SANCTUM_STATEFUL_DOMAINS` and `CORS_ALLOWED_ORIGINS` — the SPA's origin, in both. There is no wildcard.
- **Mailpit + a queue worker** for mail and notifications: `mailpit` catches every outgoing email on `http://127.0.0.1:8025`, and `QUEUE_CONNECTION=database` means a worker must be running to send them.

```bash
# In one terminal — catches mail on :1025, UI on :8025
mailpit

# In another — delivers queued notifications and emails
cd backend && php artisan queue:work --tries=3
# or php artisan queue:listen --tries=3 for autoreload
```

Without the worker, order/payment notifications queue but never send.
`notifications.enabled=false` in `config/shop.php` is what the seeder flips
so demo orders don't fire real mail.

## Development phases

| Phase | Focus | Status |
|---|---|---|
| 0 | Discovery | Complete |
| 1 | Architecture and foundation | Complete |
| 2 | Backend foundation (Laravel, MySQL, Pint, Pest) | **Complete** |
| 3 | Authentication and authorization (Sanctum, roles) | **Complete** |
| 4 | Catalog schema | **Complete** |
| 5 | Product API | **Complete** |
| 6 | React foundation | **Complete** |
| 7 | Storefront | **Complete** |
| 8 | Cart / wishlist / compare | **Complete** |
| 9 | Checkout | **Complete** |
| 10 | Orders / payments | **Complete** |
| 11 | Reviews / Q&A | **Complete** |
| 12 | Admin panel | **Complete** |
| 13 | Content / SEO | **Complete** |
| 14 | Security & Performance Hardening | **Complete** |
| 15 | Testing | **Complete** |
| 16 | Production preparation & hardening | **Complete** |
| 17 | International English & USD localization | **Complete** |

## Security & Performance Hardening Tooling (Phase 14)

### Static Security & Audit Tooling
```bash
# Scan Laravel backend routes, models, queries, and execution paths for security findings
cd backend && php artisan security:audit

# Scan frontend React/TS source and production dist/ bundle for secret leaks, unsafe HTML, or web storage credentials
cd frontend && node scripts/security-scan.mjs

# Verify production gzipped asset bundle sizes against size budgets
cd frontend && npm run check:bundle
```

### Performance Benchmarking & Maintenance
```bash
# Execute local performance benchmark load scenario measuring RPS, p50, p95, p99 against latency budgets
cd backend && php artisan perf:bench --requests=30 --users=5

# Prune unreferenced media files older than 24h from storage
cd backend && php artisan storage:prune-orphans --dry-run

# Seed high-volume test dataset (Dev only, strictly refuses in production)
cd backend && php artisan db:seed --class=PerfDatasetSeeder
```

## Testing & Quality Assurance Tooling (Phase 15)

### Universal Verification Script
Run the entire monorepo test, audit, and quality suite with a single command:
```powershell
# Fast local gate: backend tests/audits, frontend typecheck/lint/rtl/coverage/build/budgets, flow matrix
node scripts/verify.mjs

# Include full Playwright end-to-end browser suite
node scripts/verify.mjs --e2e

# Run in simulated CI mode
node scripts/verify.mjs --ci
```

### Backend Testing (Pest / PHPUnit)
```powershell
cd backend

# Run entire backend test suite with strict guardrails
php artisan test

# Run tests in randomized order to detect state leakage
php artisan test --order-by=random

# Run specific test groups
php artisan test --group=concurrency
php artisan test --group=arch
php artisan test --group=contracts

# Anti-pattern scan (detects sleeps, skipped tests, missing assertions)
php artisan tests:audit
```

### Frontend Testing (Vitest & Coverage)
```powershell
cd frontend

# Run unit and integration tests with V8 coverage report
npm run test:coverage

# Interactive watch mode
npm run test

# Validate architectural layer rules
npx vitest run src/arch.test.ts

# API contract static typecheck
npx vitest run src/contracts/contracts.test.ts
```

### End-to-End Testing (Playwright & Axe Accessibility)
```powershell
# 1. Reset and deterministically seed E2E database (requires shop_e2e schema)
cd backend && php artisan e2e:reset --env=e2e

# 2. Build E2E preview bundle
cd frontend && npm run build:e2e

# 3. Run all Playwright End-to-End Critical User Journeys (headless)
cd frontend && npm run e2e

# Run with interactive UI mode
cd frontend && npm run e2e:ui

# Run with headed browser for debugging
cd frontend && npm run e2e:headed
```

### Mutation Testing & Flake Verification
```powershell
# Run targeted mutation tests against 12 core business classes
node scripts/mutation-spotcheck.mjs

# Regenerate Critical Flows traceability matrix
node scripts/flow-matrix.mjs
```

### Production Operations & Deployment (Phase 16)
```powershell
# Strict environment validation
php artisan env:check --strict

# Infrastructure & operational health checks
php artisan ops:check

# Deliverability test for transactional mail
php artisan mail:test admin@example.com

# Reconcile pending payments older than 10 minutes
php artisan payments:reconcile --minutes=10

# Package immutable production release
node scripts/package-release.mjs

# Post-deployment HTTP smoke test
node scripts/smoke-test.mjs http://127.0.0.1:8000
```

## Architectural rules

- The API is the source of truth for price, stock, coupons, and permissions.
- Cart and order lines reference **product variants**, not products.
- `available = on_hand - reserved`. Oversell is prevented in the database, not in the UI.
- Order creation is transactional. Payment callbacks are idempotent.
- Frontend route guards are UX only. Policies and Sanctum protect data.
- Dates in MySQL are stored in Gregorian UTC and formatted for US English (`en-US`) in the SPA.
- Do not add microservices, GraphQL, CQRS, or extra brokers without a concrete need.
- No unversioned business endpoint, ever.
- Do not create a repository layer over Eloquent, and do not create `app/Domains/` before a context needs it.

## Documentation

- [Architecture overview](docs/architecture/overview.md)
- [Backend](docs/architecture/backend.md)
- [Frontend](docs/architecture/frontend.md)
- [Database](docs/architecture/database.md)
- [API](docs/api/overview.md)
- [Production Deployment & Operations](docs/deployment/README.md)
- [Decisions (ADRs)](docs/decisions/)

## Author & License

**Amirhossein Alilu** — Full-Stack Software Engineer ([GitHub](https://github.com/AmirhosseinAlilu))  
Licensed under the [MIT License](LICENSE).
