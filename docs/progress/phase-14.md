# Phase 14 — Security + Performance Hardening Progress

Branch: `feat/phase-14-hardening` (branched from `feat/phase-13-blog-seo` at `123cbfb`).

## Skills availability (verified at session start)

| Skill | Status |
|-------|--------|
| `laravel-tdd` | FOUND (loaded) |
| `db-optimizer` | FOUND (loaded) |
| `rest-api-expert` | FOUND (loaded) |
| `ui-ux-pro-max` | FOUND (loaded) |
| `emil-kowalski-ui` | FOUND (loaded) |
| `git-workflow` | FOUND (loaded) |
| `task-observer` | FOUND (loaded) |

## Audit note (M0 prerequisite)

- **Versions**: Laravel 12.69.3, PHP 8.2.8 NTS, Node v24.18.0.
- **Middleware & Exceptions**: `ApiExceptionRenderer` enforces standard JSON error envelopes across all `api/*` requests. Strict model checking enabled via `Model::shouldBeStrict(! app()->isProduction())`.
- **CORS & Sanctum**: Stateful domains configured for SPA cookies, bearer tokens supported.
- **Auditing Tooling**:
  - `php artisan security:audit` scans routes, models, queries, and execution paths against `security-audit-allowlist.json`.
  - `node scripts/security-scan.mjs` scans frontend source and production `dist/` assets.
  - `node scripts/bundle-report.mjs` calculates gzipped asset sizes and verifies against budgets.
- **Seeder & Test Helpers**: `PerfDatasetSeeder` refuses production runs. `assertQueryCount` helper records SQL queries and enforces budget caps.

## Milestones

- [x] M0 — Baseline & Audit Tooling (security:audit, security-scan, bundle-report, PerfDatasetSeeder, strict models, results.md)
- [x] M1 — Auth, Session, CORS, Headers, CSP (security-critical)
  - Equalized authentication timing via dummy bcrypt verification for nonexistent users (`LoginUser`).
  - Progressive lockout (10 failed attempts / 15m), security logging with hashed IP (`sha256(ip + app.key)`), and session fixation protection.
  - Sanctum token expiration configured (7 days default).
  - CORS hardened: exposed `Retry-After`, `X-Request-Id`, `Idempotent-Replayed`; allowed `X-Request-Id`; max-age 600.
  - Session cookies secure by default in production (`same_site => lax`, `http_only => true`).
  - Password defaults enforced across registration, password change, and reset (min 8, letters + numbers).
  - Dedicated `config/security.php` configured for CSP (modes: report-only/enforce), HSTS, and HTTPS enforcement.
  - Middlewares created and registered: `RequestId` (UUID tracing), `SecurityHeaders` (nosniff, strict-origin, permissions, X-Frame-Options DENY, CORP same-site on `/api/*` only, CSP, HSTS), `NoStoreForPrivate`.
  - Public CSP violation report endpoint `POST /api/v1/csp-report` with 8KB limit and 30/min throttle.
  - Frontend: `ApiError` captures `requestId` and `retryAfter`; `useRetryAfterCountdown` hook for 429 Retry-After UX with accessible countdown; `ErrorPage` displays tracking ID with copy button.
  - Tests: `HeadersTest.php` (7 tests), `CorsTest.php` (3 tests), `AuthHardeningTest.php` (3 tests) all passed.
- [x] M2 — Authorization, Injection & Upload Sweeps (security-critical)
  - Route Guard Inventory: verified every API route is on the public allowlist or guarded by `auth:sanctum`, and admin routes require `auth:sanctum` + `active` + `permission:*`/`role:*` (`RouteGuardTest.php`).
  - IDOR Sweep: verified cross-user access returns 404 across addresses, orders, invoices, payment initiation, notifications, reviews, and blog comments (`IdorSweepTest.php`).
  - Mass-Assignment Sweep: verified forbidden attributes (`id`, `user_id`, `role`, `is_active`, `status`) are rejected/ignored across address creation, review submission, blog comments, and registration (`MassAssignmentTest.php`).
  - Strict Model Remediation: identified and resolved `created_at` mass assignment on `AuditLog` under strict mode (SEC-007 logged in `findings.md`).
  - Injection Sweep: verified SQLi attempts, array parameter fuzzing, sort parameter whitelist enforcement, and Unicode/ZWNJ/BiDi fuzzing execute safely (`InjectionSweepTest.php`).
  - Stored XSS Sweep: verified script tags and malicious HTML are sanitized and stripped from UGC (comments, questions, reviews) before persistence (`XssStorageTest.php`).
  - Uploads Hardening: verified SVG, polyglots with PHP payloads, decompression bombs, and double extensions are rejected and neutralized (`UploadSecurityTest.php`).
  - Orphan Storage Cleanup: created `storage:prune-orphans` command with `--dry-run` support scanning disk vs database references.
- [x] M3 — Rate Limits, Logging, Ops-Lite, Retention
  - Central log redactor (`LogRedactor`) Monolog processor & tap: redacting sensitive credentials (`password`, `token`, `secret`, `card`, `cvv`, `api_key`, `authorization`, `cookie`) across all log channels.
  - Slow query notification trigger via `DB::whenQueryingForLongerThan(500ms, ...)` logging slow queries to shop channel.
  - Rate limiters registered: `uploads` (30/min), `health` (60/min), and hardened default api throttles.
  - Public health check endpoint `GET /api/v1/health` with rate limiting and fast 200 response.
  - Admin diagnostics endpoint `GET /api/v1/admin/health` (`permission:dashboard.view,settings.manage`) evaluating PDO connection/latency, cache read/write/latency, storage disk, and PHP/Laravel versions (503 if degraded).
  - Daily maintenance tasks registered in `routes/console.php`: `storage:prune-orphans`, `sanctum:prune-expired`, `model:prune`.
  - Feature test `OpsAndLoggingTest.php` passing 4 tests, 44 assertions.
- [x] M4 — Backend Performance (queries, indexes, HTTP caching, queues)
  - `db-optimizer` query review & SQL inspection: verified zero N+1 queries across products, categories, cart quotes, orders, and blog endpoints.
  - Query budget test suite (`tests/Feature/Performance/QueryBudgetTest.php`) enforcing caps: product listing $\le 7$, product detail $\le 12$, category tree $\le 2$, cart quote $\le 5$, user orders $\le 5$, blog listing $\le 5$.
  - HTTP Caching Middleware (`HttpCacheHeaders`): computes SHA-1 ETag, emits `Cache-Control: public, max-age=60, stale-while-revalidate=300`, and short-circuits with `304 Not Modified` on matching `If-None-Match`.
  - CORS hardened with `ETag` exposed and `If-None-Match` allowed in `config/cors.php`.
  - Cache Stampede Protection: `CacheVersion::remember` upgraded with atomic locking (`Cache::lock`) to prevent stampedes / dog-piling during cache expiration.
  - Queue job reliability: added retry `$tries = 3`, `$backoff = 10s`, and `$timeout = 30s` to `LogSearchTerm`.
  - Strict mode remediation: resolved missing attribute exceptions on `BrandResource`, `CategoryResource`, and `ProductDetailResource` (logged SEC-008 and SEC-009 in `findings.md`).
  - Documentation: created comprehensive MySQL indexing and query execution analysis in `docs/performance/query-notes.md`.
- [x] M5 — Frontend Performance (bundle, rendering, assets, Web Vitals)
  - Bundle size verification: verified all assets against budgets via `node scripts/bundle-report.mjs` (Entry JS 0.08 KB vs $\le 170$ KB; Main CSS 9.91 KB vs $\le 45$ KB; Max Route Chunk 13.55 KB vs $\le 80$ KB).
  - Lazy viewport queries: created `useInView` hook using `IntersectionObserver` with fallback; integrated in `HomePage` for off-screen sections (`newest`, `bestRated`, `blogPosts`), reducing initial network waterfall and avoiding layout shifts with skeleton placeholders.
  - Asset & image optimization: verified `loading="lazy"` and `decoding="async"` across images; added responsive `sizes` attribute on `ProductCard` and async decoding on `BlogPostCard`.
  - Offline status UX: created `OfflineBanner` component with live status (`role="status"`, `aria-live="polite"`), RTL tokens, and reconnect transition; mounted top-level in `App.tsx`.
  - Frontend test suite: added unit tests for `OfflineBanner` and `useInView`; verified all 111 tests passed in Vitest (`npm test`), alongside `typecheck`, `lint`, and `check:rtl`.
- [x] M6 — Load Test, Final Verification, Docs
  - Performance Benchmark Command (`php artisan perf:bench`): dev-only load testing tool generating weighted mixed scenarios (50% public GETs, 20% filtered/search, 15% auth cart, 10% checkout summary, 5% blog) across virtual user pools, measuring RPS, p50, p95, p99 latencies and enforcing budget targets.
  - Feature test `PerfBenchTest.php` passing 2 tests asserting production refusal and scenario execution.
  - k6 load test script created in `perf/k6-scenario.js`.
  - Real multi-process MySQL concurrency test `ConcurrencyTest.php` verified green (`1 passed, 2 assertions`), proving serialized inventory updates and 0 overselling.
  - Security audit command (`php artisan security:audit`) verified green with 0 vulnerabilities.
  - Frontend security scan (`node scripts/security-scan.mjs`) verified green with 0 findings.
  - Production bundle budget check (`npm run check:bundle`) verified green across all budgets.
  - Dependency audits: `composer audit` clean (0 advisories); `npm audit` 4 test-runner dev vulnerabilities documented and justified in `docs/security/dependencies.md`.
  - Framework optimization cycle: `php artisan optimize` and `php artisan optimize:clear` round trip verified clean.
  - Maintenance scheduler: `php artisan schedule:list` verified all 5 jobs registered.
  - Documentation suite created:
    - `docs/security/threat-model.md`
    - `docs/security/findings.md`
    - `docs/security/dependencies.md`
    - `docs/security/checklist.md`
    - `docs/performance/results.md`
    - `docs/performance/query-notes.md`
    - `docs/performance/lighthouse-checklist.md`
    - `docs/deployment/hardening-and-ops.md`
    - `docs/architecture/backend.md` (Security & Performance architecture)
    - `docs/architecture/frontend.md` (Security & Performance architecture)
    - `README.md` (Tooling commands, development phases)

## Skills Evidence Table

| Skill | Milestones Governed | Tangible Evidence / Artifacts |
|---|---|---|
| `task-observer` | M0 – M6 | Milestone checklists and progress tracking in `docs/progress/phase-14.md` |
| `laravel-tdd` | M0 – M4, M6 | 60 passing backend security and performance tests in `tests/Feature/Security` and `tests/Feature/Performance`; `PerfBenchTest.php` |
| `db-optimizer` | M0, M4, M6 | Strict Eloquent mode enforcement, `QueryBudgetTest.php`, atomic cache locking in `CacheVersion`, MySQL indexing and query analysis in `docs/performance/query-notes.md`, real multi-process concurrency verification in `ConcurrencyTest.php` |
| `rest-api-expert` | M1, M3, M4 | Security response headers (`SecurityHeaders`), CSP report ingestion, HTTP cache middleware (`HttpCacheHeaders`) with ETag and 304 Not Modified, central rate limiting architecture, health check endpoints |
| `ui-ux-pro-max` | M1, M5 | Accessible 429 countdown (`useRetryAfterCountdown`), request tracking error display (`ErrorPage`), offline connection banner (`OfflineBanner`), logical CSS design token compliance |
| `emil-kowalski-ui` | M5 | Non-layout-shifting skeleton placeholders, smooth opacity transitions on connection state changes |
| `git-workflow` | M0 – M6 | Branch `feat/phase-14-hardening`, atomic conventional commits (`chore(security):`, `feat(security):`, `feat(ops):`, `perf(backend):`, `perf(frontend):`, `docs(hardening):`) |
