# Phase 17 — Automation & AI Agent Integration (n8n) Progress

**Branch**: `feat/phase-17-automation`  
**Started**: 2026-10-28  
**Status**: COMPLETE (All Milestones M0 through M5 Finished & Verified)

---

## 1. Skills Evidence Table

| Skill | Verified Status | Location / Point of Use | Evidence / Purpose |
| :--- | :--- | :--- | :--- |
| `task-observer` | FOUND | Progress tracking (`docs/progress/phase-17.md`) | Tracking milestone starts/ends, progress reporting, checklist validation |
| `git-workflow` | FOUND | Throughout all milestones | Branch `feat/phase-17-automation`, atomic conventional commits, clean staging |
| `laravel-tdd` | FOUND | `backend/tests/Feature/Integrations/` | Test-first TDD implementation for client auth, webhooks, and agent tools |
| `db-optimizer` | FOUND | M1 outbox claims, M2 query budgets | Outbox concurrency leases, indexes, query counts (≤ 8 per tool), pruning |
| `rest-api-expert` | FOUND | M0, M1, M2 API design | Strict envelopes, scopes, rate-limiting, Stripe-style webhook signatures |
| `ui-ux-pro-max` | FOUND | M3 admin integrations screens | Accessible RTL admin UI for clients, webhooks, delivery logs, and drafts |
| `emil-kowalski-ui` | FOUND | M3 dialogs/toasts | Restrained micro-interactions for one-time key reveal and toast notices |

---

## 2. Audit Note (M0 Baseline)

- **Existing Events & Listeners**: OrderPlaced, OrderPaid, OrderCancelled, OrderShipped, OrderDelivered, PaymentFailed, QuestionAnswered, ReviewApproved, ReviewRejected.
- **Alert System**: `AlertNotifier` supports log, webhook, telegram channels with 15-minute deduplication throttling.
- **Logging & Redaction**: `LogRedactor` active on all log channels; to be extended with `shk_` and `whsec_` patterns.
- **Settings & Permissions**: `AdminPermissions` dictionary holds `self::ALL` with role bundles (`manager`, `product_manager`, `order_manager`, `content_manager`). Adding `integrations.manage` (Admin only) and `drafts.review` (Admin, Manager, Content Manager).
- **Text & Link Sanitation**: `UserTextSanitizer` cleans input; `LinkDetector` detects URLs, emails, and phone numbers.
- **Testing & Safety Tooling**: `security:audit`, `tests:audit`, `flow-matrix.mjs`, `check-case.mjs`, `check-dist.mjs`, `verify.mjs`.

---

## 3. Milestone Checklist

- [x] **M0 — Foundation: API Clients, Scopes, Kill Switch**
  - [x] Configuration `config/integrations.php` with defaults, thresholds, and kill-switch setting.
  - [x] Permissions `integrations.manage` and `drafts.review` added to `AdminPermissions` and seeded.
  - [x] Database migrations: `api_clients` and `api_client_audits`.
  - [x] API Key format `shk_<env>_<key_id>_<secret>` with SHA-256 hash storage and constant-time lookup.
  - [x] Dedicated `api-client` authentication guard and `scope:<name>` middleware with CIDR, lockout, and rate limiting.
  - [x] Global kill switch via `integrations.enabled` setting.
  - [x] Redaction in `LogRedactor` and `AlertNotifier` for `shk_` and `whsec_`.
  - [x] Admin API (`/api/v1/admin/integrations/api-clients`) for client management and one-time key reveal.
  - [x] Full TDD suite for M0 (18 feature tests + 5 unit tests green).

- [x] **M1 — Outbound Webhooks (Outbox)**
  - [x] Schema: `webhook_endpoints` and `webhook_deliveries` with concurrency indexes.
  - [x] Event catalog and `WebhookEventMapper` with strict data minimization (PII-free, optional contact masking).
  - [x] Stripe-style HMAC-SHA256 signature generator and dual-secret grace rotation.
  - [x] Shared test vectors `docs/integrations/signature-test-vectors.json` verified in PHP and Node (`scripts/webhook-verify.mjs`).
  - [x] Outbox delivery engine with atomic lease locking (`webhooks:dispatch-due`, backoff retries, auto-disable).
  - [x] SSRF defense (`WebhookUrlGuard`) with DNS rebinding prevention via IP pinning.
  - [x] Admin API (`/api/v1/admin/integrations/webhook-endpoints`) with test ping and resend.
  - [x] Full TDD suite for M1.

- [x] **M2 — Agent Tool API & Human-Approved Drafts**
  - [x] Agent routes under `/api/v1/agent` with strict envelope, response size cap, and list limit.
  - [x] Product tools (`search_products`, `get_product`, `list_categories`).
  - [x] Order tool (`lookup_order` with timing equalization, verification by phone_last4/email, and lockout).
  - [x] Operations tools (`low_stock`, `daily_report`, `pending_reviews`, `unanswered_questions`).
  - [x] Action tools (`draft_answer`, `draft_review_triage`, `add_order_note`).
  - [x] Schema `agent_drafts` and admin review/approval API (`/api/v1/admin/drafts`).
  - [x] Forbidden-surface route snapshot test and untrusted text wrapper.
  - [x] Tool catalog generator `php artisan integrations:tools {--check}` and `docs/integrations/agent-tools.json`.
  - [x] Full TDD suite for M2 (24 tests green).

- [x] **M3 — Admin UI: `/admin/integrations`**
  - [x] Admin routes, navigation links, and permission gates.
  - [x] Overview screen with kill switch toggle and metric summaries.
  - [x] API Clients management and one-time key reveal dialog with confirmation gate.
  - [x] Webhook Endpoints management, event subscription selector, and test-ping trigger.
  - [x] Webhook Delivery Log with status badges and manual resend action.
  - [x] Drafts approval queue with diff viewer, inline editing, and reject reason modal.
  - [x] Frontend tests and RTL validation (`check:rtl`).

- [x] **M4 — n8n Deployment Kit & Workflow Templates**
  - [x] Docker Compose setup `deploy/n8n/docker-compose.yml` with secure environment settings.
  - [x] Nginx reverse-proxy configuration `deploy/nginx/automation.conf` with IP allow-list.
  - [x] 6 production workflow templates in `integrations/n8n/workflows/` with mandatory guardrail prompts.
  - [x] Workflow validator `scripts/validate-n8n-workflows.mjs` verifying security constraints.
  - [x] Sandbox signature verification test running template Code node against test vectors.
  - [x] Documentation `docs/integrations/n8n.md`.

- [x] **M5 — Hardening, E2E, CI, Docs, Final Verification**
  - [x] Security audit update: agent routes classified as `api-client`, route-guard test updated.
  - [x] Critical Flows matrix update: CF-17 (Webhooks) and CF-18 (Agent Tools & Drafts).
  - [x] Environment validator `env:check` updated for integrations rules.
  - [x] Playwright E2E tests for client auth, webhook outbox, kill switch, and draft approvals (`13-integrations-drafts.spec.ts`).
  - [x] Comprehensive documentation in `docs/integrations/overview.md`.
  - [x] Full verification suite (`verify.mjs` — 20/20 tasks passing green).
