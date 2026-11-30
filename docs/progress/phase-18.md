# Phase 18 — Phone-First Identity, SMS & Consent-Based Messaging Progress

**Branch**: `feat/phase-18-phone-messaging`  
**Started**: 2026-10-29  
**Status**: IN PROGRESS (Starting M0)

---

## 1. Skills Evidence Table

| Skill | Verified Status | Location / Point of Use | Evidence / Purpose |
| :--- | :--- | :--- | :--- |
| `task-observer` | FOUND | Progress tracking (`docs/progress/phase-18.md`) | Milestone status updates, task observation, checklist tracking |
| `git-workflow` | FOUND | Branch `feat/phase-18-phone-messaging` | Atomic conventional commits, clean staging, scope enforcement |
| `laravel-tdd` | FOUND | `backend/tests/Feature/Messaging/` | TDD workflow, failing Pest tests first for OTP, phone, SMS & consent |
| `db-optimizer` | FOUND | Migrations, outbox claims, rate limits | Indexes on challenge/sms/consent tables, atomic lease locking, query budgets |
| `rest-api-expert` | FOUND | OTP, phone, consent, unsubscribe APIs | Generic enumeration defense, standard error codes, Retry-After headers, clean envelopes |
| `ui-ux-pro-max` | FOUND | Frontend auth, preferences, unsubscribe | Accessible RTL phone input, segmented OTP code entry, restrained motion |
| `emil-kowalski-ui` | FOUND | Step transitions, countdowns, toasts | Smooth layout transitions, micro-interactions, reduced-motion compliance |

---

## 2. Audit Note (M0 Baseline)

1. **Authentication Architecture**:
   - `LoginUser` & `RegisterUser` authenticate through `Auth::guard('web')->login($user)` and `$request->session()->regenerate()`.
   - To avoid duplication between password login, registration, and new OTP authentication, an `IssueAuthSession` action will centralize session regeneration, remember cookie, and security logging.
   - SPA session cookie mode (`web` guard via Sanctum) is standard.
2. **Users Schema**:
   - `users` currently has non-nullable `name`, `email` (unique), and `password`.
   - New migration will make `email` and `password` nullable, allowing NULLs without violating unique index constraints in MySQL, and add `verified_phone` (varchar 16, nullable unique) + `phone_verified_at` (timestamp, nullable).
3. **Existing Phone & Email Usage Across Codebase**:
   - `Address`: has `recipient_phone` validated with `regex:/^09\d{9}$/`.
   - `Order`: snapshots `address_recipient_phone` and `customer_phone`.
   - `LookupOrderController` (Phase 17): checks `phone_last4` against order phone snapshots.
   - `PublicName`: handles empty or null names gracefully with `'Customer'` fallback.
   - `LogRedactor` & `AlertNotifier`: currently redact `shk_` and `whsec_` secrets; will be extended to redact phone numbers (`E.164` and `09...`), 6-digit OTP codes, and SMS provider API keys.
   - Mail notifications: already skipped if recipient has no email address.
4. **Permissions & Settings**:
   - `AdminPermissions` dictionary holds `self::ALL`. We will add `messaging.view` and `messaging.manage`.
   - Settings allow-list will include `messaging.sms.enabled` as the global kill switch.
5. **Testing & Tooling**:
   - `security:audit`, `tests:audit`, `flow-matrix.mjs`, `check-case.mjs`, `verify.mjs` will be extended with CF-19 (Phone/OTP identity) and CF-20 (Consent & messaging pipeline).

---

## 3. Milestone Checklist

- [x] **M0 — Foundation: Phone Model, Messaging Core**
  - [x] Configuration `config/messaging.php` and settings allow-list `messaging.sms.enabled`.
  - [x] Permissions `messaging.view` and `messaging.manage` added to `AdminPermissions` and seeded.
  - [x] Migrations: `users` (nullable email/password, `verified_phone`, `phone_verified_at`), `otp_challenges`, `sms_messages`, `communication_consents`, `communication_preferences`, `message_suppressions`.
  - [x] Core services: `PhoneNumber`, `MessagingHasher`, `SmsGatewayInterface` (`LogSmsGateway`, `NullSmsGateway`, `KavenegarSmsGateway`), `SmsTemplateRegistry`, `SmsSender`, `SendSmsJob`.
  - [x] Redaction: `LogRedactor` and `AlertNotifier` redact phone numbers, OTP codes, and provider API keys.
  - [x] Commands: `phones:audit`, `messaging:prune`, `sms:status`.
  - [x] `env:check` & `ops:check` extensions for messaging.
  - [x] Full TDD suite for M0 (46 tests green, 127 assertions).

- [x] **M1 — OTP Authentication (Security-Critical)**
  - [x] Action `IssueAuthSession` reusing session regeneration and security logging.
  - [x] Rate limiters for `otp-request` and `otp-verify`.
  - [x] Endpoints: `POST /api/v1/auth/otp/request`, `POST /api/v1/auth/otp/verify`.
  - [x] Uniform responses against enumeration, timing equalization, 15-minute progressive lockout after 5 burns.
  - [x] Concurrency protection with `lockForUpdate` and atomic conditional consumption.
  - [x] Dev/E2E command `php artisan e2e:last-otp {phone}`.
  - [x] Full TDD suite for M1.

- [x] **M2 — Phone Management, Security Notices, Transactional SMS**
  - [x] Endpoints: `POST /api/v1/account/phone/otp`, `POST /api/v1/account/phone/confirm`, `DELETE /api/v1/account/phone`.
  - [x] Endpoint: `PUT /api/v1/account/credentials` (add email/password with fresh OTP).
  - [x] Admin endpoint: `POST /api/v1/admin/users/{id}/unlink-phone`.
  - [x] `SmsChannel` for Phase 10 notification pipeline (`OrderPaidNotification`, `OrderShippedNotification`, `security_phone_changed`).
  - [x] Full TDD suite for M2.

- [x] **M3 — Consent Ledger, Preferences, Unsubscribe, Suppression**
  - [x] `ConsentService` append-only ledger + preferences synchronization.
  - [x] Endpoints: `GET/PUT /api/v1/account/preferences`, `GET/POST /api/v1/unsubscribe/{token}`, `POST /api/v1/unsubscribe/{token}/one-click`.
  - [x] Inbound SMS STOP webhook: `POST /api/v1/webhooks/sms/inbound/{provider}/{secret}`.
  - [x] Admin endpoints: `/api/v1/admin/messaging/overview`, `/api/v1/admin/messaging/settings`, `/api/v1/admin/messaging/sms`, `/api/v1/admin/messaging/suppressions`.
  - [x] Optional `marketing_consent` in registration and checkout.
  - [x] Full TDD suite for M3.

- [x] **M4 — Automated Messages: Abandoned Cart & Back-In-Stock**
  - [x] Migrations: `stock_alerts`, `automated_message_log`.
  - [x] Back-in-stock alerts endpoints: `POST/GET/DELETE /api/v1/stock-alerts`.
  - [x] Trigger on stock increase with chunked `NotifyStockAlertsJob`.
  - [x] Hourly command `php artisan messages:abandoned-cart`.
  - [x] Central `MarketingSendGuard`.
  - [x] Full TDD suite for M4.

- [x] **M5 — Frontend Implementation**
  - [x] Redesigned phone-first auth flow (phone entry, segmented 6-digit OTP code, countdown, fallback to password).
  - [x] Account phone verification & management section.
  - [x] Account communication preferences page.
  - [x] Public `/unsubscribe/:token` page.
  - [x] Product page "Notify Me When Back in Stock" button & modal.
  - [x] Admin `/admin/messaging` screens (overview, logs, suppressions, unlink phone).
  - [x] Frontend tests, a11y, RTL logical classes check.

- [x] **M6 — Hardening, E2E, CI, Docs, Final Verification**
  - [x] Security sweeps, enumeration tests, SMS-bombing tests, brute-force & takeover simulations.
  - [x] Playwright E2E suite (`@cf-19`, `@cf-20`).
  - [x] Flow matrix update (CF-19 & CF-20).
  - [x] Comprehensive documentation in `docs/messaging/`.
  - [x] Universal verification suite (`verify.mjs`).

---

## Phase 18 Delivery Status: COMPLETE (M0 - M6)
- **M0**: Core Phone Model, SMS Outbox, Gateways (`Log`, `Null`, `Kavenegar`), Cryptographic Privacy Hasher, Template Registry.
- **M1**: Security-Hardened OTP Authentication (Timing Equalization, Rate Limiting, Progressive Lockout, Concurrency Locks).
- **M2**: Phone Management, Step-up Security, Account Unlink, Transactional SMS Channel Integration.
- **M3**: Append-Only Consent Ledger, Preferences Matrix, RFC 8058 One-Click Unsubscribe, Inbound STOP Webhook, Admin Messaging Dashboard.
- **M4**: Automated Messaging Engine (Back-in-Stock Alerts, Abandoned Cart Recovery, 6-Gate `MarketingSendGuard`, Quiet Hours).
- **M5**: Customer & Admin Frontend UX (Phone-first Login, OTP Segmented Input, Preferences Page, Stock Alert Modal, Admin Messaging Console).
- **M6**: Hardening, Critical Flows Matrix (CF-19 & CF-20), E2E Spec (`14-phone-otp-messaging.spec.ts`), Operations & Compliance Documentation.

