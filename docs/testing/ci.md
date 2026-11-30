# Continuous Integration (CI) Pipeline Guide

This document describes the Continuous Integration architecture, workflow orchestration, environment policies, and portability guidelines for the NovaTech Store platform.

---

## 1. Workflow Architecture

The project maintains two distinct GitHub Actions workflows in `.github/workflows/`:

```
┌────────────────────────────────────────────────────────┐
│                   Pull Request / Push                  │
└───────────────────────────┬────────────────────────────┘
                            │
              ┌─────────────┴─────────────┐
              ▼                           ▼
     ┌─────────────────┐         ┌─────────────────┐
     │   Backend Gate  │         │  Frontend Gate  │
     │  (PHP 8.2/MySQL)│         │    (Node 22)    │
     └────────┬────────┘         └────────┬────────┘
              │                           │
              └─────────────┬─────────────┘
                            ▼
                   ┌─────────────────┐
                   │     E2E Gate    │
                   │ (Playwright CI) │
                   └─────────────────┘
```

### 1.1 `ci.yml` (Pre-Merge Quality Gate)
- **Trigger**: Every push to `main`, `feat/**`, `fix/**`, and all Pull Requests to `main`.
- **Concurrency**: Cancels redundant in-progress runs on the same branch.
- **Jobs**:
  1. `backend`:
     - MySQL 8.0 container service on port 3306.
     - PHP 8.2 with all required extensions (`pdo_mysql`, `bcmath`, `gd`, `intl`, `xml`).
     - Composer dependency caching.
     - Migrations execution on `shop_testing`.
     - Full Pest/PHPUnit test suite execution with strict guardrails.
     - Static security audit (`php artisan security:audit`).
     - Test anti-pattern audit (`php artisan tests:audit`).
  2. `frontend`:
     - Node 22 LTS with `npm ci` caching.
     - Strict TypeScript typechecking (`npm run typecheck`).
     - ESLint analysis (`npm run lint`).
     - CSS logical-property direction validation (`npm run check:rtl`).
     - Vitest unit & integration tests with V8 coverage (`npm run test:coverage`).
     - Uploads LCOV coverage report as a build artifact (7-day retention).
     - Production Vite bundle compilation (`npm run build`).
     - Gzipped bundle size budget verification (`npm run check:bundle`).
     - Frontend security & secret leak scan (`node scripts/security-scan.mjs`).
  3. `e2e` (Depends on `backend` and `frontend` passing):
     - Spins up MySQL `shop_e2e`.
     - Resets and deterministically seeds data via `php artisan e2e:reset --env=e2e`.
     - Builds frontend preview bundle (`npm run build:e2e`).
     - Installs Playwright Chromium browser binaries and system dependencies.
     - Executes all 12 Critical User Journeys across desktop and mobile viewports.
     - Archives Playwright failure artifacts (traces, videos, screenshots) on failure.

---

### 1.2 `nightly.yml` (Stress & Mutation Verification)
- **Trigger**: Scheduled cron `0 2 * * *` (02:00 UTC daily) and manual `workflow_dispatch`.
- **Jobs**:
  1. `nightly-concurrency`:
     - Executes database race condition and concurrency group tests (`php artisan test --group=concurrency`).
     - Runs the 26 targeted business mutation checks (`node scripts/mutation-spotcheck.mjs`).

---

## 2. Secrets & Environment Safety Policy

1. **Zero Production Secrets**: CI workflows must NEVER access production database credentials, payment API keys, or production Sanctum keys.
2. **Ephemeral Dummy Keys**:
   - `APP_KEY`: Generated via `php artisan key:generate` or fixed dummy test key `base64:testing_key_only`.
   - `DB_HOST`: `127.0.0.1` (container service).
   - `DB_PASSWORD`: Empty string (`''`).
   - `MOCK_PAYMENT_GATEWAY`: Enabled (`true`) for simulated transactions.
3. **Database Guardrails**:
   - Backend `TestCase.php` rejects any connection where the database name does not end in `_testing` or `_e2e`.
   - `E2EResetCommand.php` hard-fails if `APP_ENV !== 'e2e'`.

---

## 3. Local Parity Verification (`verify.mjs`)

Developers can run the exact verification pipeline locally before opening a pull request:

```powershell
# Fast local gate (backend + frontend audits, tests, budgets, and flow matrix)
node scripts/verify.mjs

# Full gate including Playwright E2E suite
node scripts/verify.mjs --e2e

# Simulated CI mode
node scripts/verify.mjs --ci
```

---

## 4. Portability Guide (Non-GitHub Environments)

To port this pipeline to GitLab CI or Bitbucket Pipelines:

### GitLab CI (`.gitlab-ci.yml`) Translation
```yaml
stages:
  - test
  - e2e

backend-test:
  stage: test
  image: php:8.2
  services:
    - mysql:8.0
  variables:
    MYSQL_DATABASE: shop_testing
    MYSQL_ALLOW_EMPTY_PASSWORD: "yes"
  script:
    - cd backend && composer install
    - php artisan test
    - php artisan security:audit
    - php artisan tests:audit

frontend-test:
  stage: test
  image: node:22
  script:
    - cd frontend && npm ci
    - npm run typecheck
    - npm run lint
    - npm run check:rtl
    - npm run test:coverage
    - npm run build
    - npm run check:bundle
```

### Docker Compose Local Emulation
To run CI locally inside isolated Docker containers:
```bash
docker compose -f docker-compose.ci.yml up --abort-on-container-exit
```
