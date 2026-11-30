# Pre-Launch Security Checklist (Phase 14)

A checklist for operations and engineering teams prior to deploying the platform into staging and production environments.

## 1. Environment & Configuration
- [ ] `APP_DEBUG=false` confirmed in `.env.production`.
- [ ] `APP_ENV=production` configured.
- [ ] `APP_KEY` securely generated with 256-bit entropy (`base64:...`).
- [ ] `SESSION_SECURE_COOKIE=true` and `SESSION_HTTP_ONLY=true` active.
- [ ] `SANCTUM_STATEFUL_DOMAINS` restricted to verified production domains only (no wildcard).
- [ ] `CORS_ALLOWED_ORIGINS` restricted to explicit production frontend URLs (no wildcard).
- [ ] `TRUSTED_PROXIES` set to reverse proxy / Cloudflare IP ranges.
- [ ] `DB_PASSWORD` set to a strong, rotated credential.

## 2. Network & HTTP Headers
- [ ] HTTPS enforced with valid TLS 1.3 certificate.
- [ ] `SecurityHeaders` middleware active:
  - [ ] `X-Content-Type-Options: nosniff`
  - [ ] `X-Frame-Options: DENY`
  - [ ] `Referrer-Policy: strict-origin-when-cross-origin`
  - [ ] `Permissions-Policy` disabling camera, microphone, geolocation.
  - [ ] `Strict-Transport-Security` enabled in production.
- [ ] Content Security Policy (CSP):
  - [ ] Verified in `report-only` mode via `/api/v1/csp-report`.
  - [ ] Switched to `enforce` mode before public launch (`security.csp.mode = enforce`).
- [ ] Cache-Control:
  - [ ] Authenticated private endpoints return `Cache-Control: no-store, private`.
  - [ ] Public catalog endpoints return `ETag` and `max-age=60, stale-while-revalidate=300`.

## 3. Authentication & Access Control
- [ ] Progressive login rate limiter active (10 failures / 15m lockout with `Retry-After`).
- [ ] Password policy enforced: minimum 8 characters, letters and numbers.
- [ ] Password change/reset revokes all active Sanctum tokens and terminates existing sessions.
- [ ] All administrative routes verified behind `auth:sanctum` + `active` + `permission:*`.
- [ ] Zero routes expose direct model binding bypassing ownership checks (IDOR verification).

## 4. Input Validation & Content Security
- [ ] `Model::shouldBeStrict(! app()->isProduction())` tested clean.
- [ ] Zero unescaped string interpolations in raw database queries (`DB::raw`, `whereRaw`).
- [ ] User-generated content (reviews, questions, comments) sanitized and stored as plain text.
- [ ] Static scan `php artisan security:audit` returns 0 findings.
- [ ] Frontend scan `node scripts/security-scan.mjs` returns 0 findings.

## 5. Storage & File Uploads
- [ ] Uploaded media processed through `ImageProcessor` (re-encoded via GD, EXIF/GPS stripped, random hexadecimal names).
- [ ] SVG uploads strictly rejected.
- [ ] Upload directories (`storage/app/public`) configured with no PHP script execution in Nginx/Apache.
- [ ] Scheduled orphan file pruning (`php artisan storage:prune-orphans`) enabled.

## 6. Logging, Monitoring & Maintenance
- [ ] Sensitive parameter logging redaction verified (`LogRedactor` active on all channels).
- [ ] Slow query logging (`DB::whenQueryingForLongerThan(500)`) enabled.
- [ ] Dedicated `security` log channel active with 30-day retention.
- [ ] Health endpoints active:
  - [ ] Public: `GET /api/v1/health` (no sensitive version or server info).
  - [ ] Admin: `GET /api/v1/admin/health` (gated by `dashboard.view` permission).
- [ ] Cron schedule active running `php artisan schedule:run` every minute.
