# Integrations & Automation Architecture (Phase 17)

This document details API client authentication, outbound transactional webhooks, scoped AI agent tools, and emergency kill-switch controls in NovaTech Store.

---

## 1. Design Principles & Security Guardrails

The automation and AI agent platform enforces four core invariants:

1. **Human-in-the-Loop**:
   - External LLMs and automation workflows **can never mutate critical store entities directly** (prices, stock levels, order statuses, coupons, refunds, or user permissions).
   - All agent suggestions are stored as `AgentDraft` proposals and executed only after explicit human review at `/admin/drafts` by staff holding `drafts.review`.
2. **Global Kill Switch**:
   - Toggling the kill switch in `/admin/integrations` (or `integrations.enabled = false`) immediately halts all agent token authentication, tool endpoints, and outbound webhook dispatches with `503 Service Unavailable`.
3. **Untrusted Data Envelope**:
   - Any user-authored content (reviews, questions, comments) is stripped of control characters and bidirectional overrides via `UserTextSanitizer` and wrapped in `{ "untrusted": { "text": "..." } }`.
4. **Anti-Prompt-Injection Delimiters**:
   - Workflow prompts enclose untrusted input with `[UNTRUSTED_CONTENT_START]` / `[UNTRUSTED_CONTENT_END]` markers and instruct the LLM to treat enclosed text strictly as data.

---

## 2. Service Authentication (API Clients & Scopes)

### 2.1 Token Format
API client tokens follow a structured prefix convention:
```text
shk_<env>_<key_id>_<secret>
```
- Example: `shk_live_a1b2c3d4_8f0e4b2a9c1d...`
- The raw token is displayed **exactly once** upon creation in `/admin/integrations`; only its SHA-256 hash is persisted in the database.

### 2.2 Least-Privilege Scopes
| Scope | Capabilities |
| :--- | :--- |
| `catalog:read` | Search and read active products, variants, and category hierarchies |
| `orders:lookup` | Look up order summary via dual verification (order number + email or phone last 4) |
| `inventory:read` | Read low-stock variants (`low_stock`) |
| `reports:read` | Fetch daily aggregated revenue (USD cents) and order volume without PII |
| `reviews:read` | Fetch pending reviews and unanswered product questions |
| `drafts:write` | Submit `AgentDraft` replies or triage recommendations for approval |
| `orders:notes` | Append internal staff/support notes to orders |

---

## 3. Outbound Webhook Outbox Engine

Webhooks use a transactional **Outbox Pattern** so domain transactions never block on HTTP network I/O and deliveries are guaranteed at-least-once:

```text
Domain Event -> WebhookDispatcher -> WebhookDeliveries (status: pending)
                                             |
                                 Scheduled Cron / Worker
                                             |
                               Atomic Lease Lock (UUID + 60s lease)
                                             |
                              SSRF & DNS Rebind Check (WebhookUrlGuard)
                                             |
                              HMAC-SHA256 Signing (Dual Secret Grace)
                                             |
                         HTTP POST -> 2xx OK -> status: delivered
                                   -> Error/Timeout -> Exponential Backoff Retries
                                                    -> Max Retries Exceeded -> status: failed
                                                    -> Failures >= 10 -> Endpoint Auto-Disabled
```

### 3.1 Signature Verification
Every outbound webhook includes:
```http
X-Shop-Signature: t=1700000000,v1=8bb240d097bba8f8615a7155f934d08572b8e22cd21317e1cf17a189f382d2e5
```
- Consumers compute `HMAC-SHA256(secret, "${timestamp}.${raw_payload}")` and compare signatures in constant time.

---

## 4. Agent Tool API (`/api/v1/agent/*`)

The canonical tool schema (`OpenAPI / JSON Schema`) is published at `docs/integrations/agent-tools.json` and dynamically via `GET /api/v1/agent/tools`.

| Endpoint | Method | Required Scope | Description |
| :--- | :--- | :--- | :--- |
| `/api/v1/agent/products/search` | GET | `catalog:read` | Search active products by keyword/category |
| `/api/v1/agent/products/{id_or_slug}` | GET | `catalog:read` | Read product details and variants |
| `/api/v1/agent/categories` | GET | `catalog:read` | Retrieve category hierarchy |
| `/api/v1/agent/orders/lookup` | POST | `orders:lookup` | Dual-factor order lookup (timing-equalized, progressive lockout) |
| `/api/v1/agent/inventory/low-stock` | GET | `inventory:read` | List low-stock variants |
| `/api/v1/agent/reports/daily` | GET | `reports:read` | Daily sales metrics without customer PII |
| `/api/v1/agent/reviews/pending` | GET | `reviews:read` | Reviews awaiting moderation |
| `/api/v1/agent/questions/unanswered` | GET | `reviews:read` | Unanswered product questions |
| `/api/v1/agent/drafts` | POST | `drafts:write` | Queue AI draft for human review |
| `/api/v1/agent/orders/{order}/notes` | POST | `orders:notes` | Record internal support note |

---

## 5. Verification & Operations

### 5.1 Verification Commands
```powershell
# Verify tool catalog parity against Laravel router and schema
php backend/artisan integrations:tools --check

# Manually dispatch queued webhook deliveries
php backend/artisan webhooks:dispatch-due --limit=50

# Prune expired webhook delivery logs (default: 30 days)
php backend/artisan webhooks:prune --days=30

# Test signature vectors in Node.js
node scripts/webhook-verify.mjs --test

# Validate n8n workflows and Verify Signature node in VM sandbox
node scripts/validate-n8n-workflows.mjs
```

### 5.2 Re-enabling Auto-Disabled Webhooks
If an endpoint fails 10 consecutive times and becomes auto-disabled (`is_active = false`):
1. Open `/admin/integrations` and click edit on the disabled endpoint.
2. Re-enable the endpoint (`Active`).
3. Click **Send Test Ping** to confirm connectivity.
