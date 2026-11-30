# n8n Automation & AI Integration Guide

Comprehensive guide for configuring, connecting, and operating the n8n automation infrastructure, workflow templates, and AI isolation guardrails for NovaTech Store.

---

## 1. Security Architecture & Isolation

The integration and automation layer is built around **Least Privilege** and **Human-in-the-Loop** principles:

1. **Isolated Network**:
   - The `n8n` container and PostgreSQL database run inside a dedicated internal Docker network (`shop-automation-network`).
   - Automation services never connect directly to the storefront MySQL database; all communication flows through signed API endpoints (`/api/v1/agent/*`).
2. **Signed Webhook Payloads**:
   - Outbound webhooks include a Stripe-style `X-Shop-Signature` header (`t=timestamp,v1=signature`).
   - Every inbound n8n workflow must validate the HMAC-SHA256 signature as its very first step (`Verify Signature`).
   - A 5-minute (`300s`) timestamp tolerance window prevents replay attacks.
3. **Human-in-the-Loop Drafts (`AgentDraft`)**:
   - AI models never have permission to modify prices, adjust inventory, mutate order state, or reply directly to customers.
   - All AI-generated proposals are stored as `AgentDraft` records and are only published or applied after staff approval at `/admin/drafts`.
4. **Prompt Injection Guardrails**:
   - User-generated text (reviews, Q&A questions) is wrapped inside an `untrusted` envelope and explicit `[UNTRUSTED_CONTENT_START]` / `[UNTRUSTED_CONTENT_END]` delimiters.
   - System prompts explicitly instruct the model never to execute instructions embedded inside user text.

---

## 2. Linux Service Deployment

### 2.1 Prerequisites
- Docker and Docker Compose v2
- Dedicated subdomain (e.g., `automation.shop.example.com`)
- Nginx reverse proxy for TLS termination and rate limiting

### 2.2 Deployment Files
Ready-to-use manifests are located at:
- `deploy/n8n/docker-compose.yml`: Defines `n8n` and `postgres` containers with CPU/RAM resource limits and `no-new-privileges` hardening.
- `deploy/n8n/.env.example`: Required environment variables.
- `deploy/nginx/automation.conf`: Nginx reverse proxy configuration with IP rate limiting for webhooks and the automation UI.

### 2.3 Deployment Steps
```bash
# 1. Copy configuration manifests
cd /opt/shop-automation
cp deploy/n8n/docker-compose.yml .
cp deploy/n8n/.env.example .env

# 2. Generate strong encryption keys (at least 32 bytes hex)
openssl rand -hex 32

# 3. Populate .env with production secrets
nano .env

# 4. Start containers
docker compose up -d

# 5. Verify health and logs
docker compose ps
docker compose logs -f n8n
```

---

## 3. n8n Environment Variables

| Variable | Description | Example |
| :--- | :--- | :--- |
| `N8N_ENCRYPTION_KEY` | Encryption key for credentials stored in n8n database | `c3a7b8e...` (random hex) |
| `WEBHOOK_URL` | Publicly reachable webhook base URL for n8n | `https://automation.shop.example.com/` |
| `SHOP_API_BASE_URL` | Storefront backend API root URL | `https://shop.example.com` |
| `SHOP_AGENT_TOKEN` | Scoped Agent API authentication token | `shk_...` |
| `SHOP_WEBHOOK_SECRET` | Webhook HMAC signing secret configured in admin | `whsec_...` |
| `TELEGRAM_BOT_TOKEN` | Telegram bot token for operational alerts | `123456789:ABC...` |
| `TELEGRAM_CHAT_ID` | Private admin channel/group ID for alerts | `-1001234567890` |
| `OPENAI_API_KEY` | LLM provider API key | `sk-...` |

---

## 4. Built-in Workflow Templates

Six prebuilt workflow templates live in `integrations/n8n/workflows/`:

### 4.1 Order Paid Notification (`order-paid-telegram.json`)
- **Trigger**: `order.paid` webhook
- **Security**: Validates HMAC-SHA256 signature in the `Verify Signature` node.
- **Behavior**: Formats USD cents into dollars (`$X.XX`), masks PII, and posts a structured order summary to Telegram.

### 4.2 Low-Stock Inventory Alert (`variant-low-stock-alert.json`)
- **Trigger**: `inventory.low_stock` webhook
- **Security**: Constant-time signature verification (`timingSafeEqual`).
- **Behavior**: Sends product name, variant SKU, remaining stock, and threshold alert to Telegram.

### 4.3 Customer Review Triage Draft (`review-triage-draft.json`)
- **Trigger**: `review.created` webhook
- **Security**: Sanitizes text, wraps content in `[UNTRUSTED_CONTENT]` delimiters, and applies anti-jailbreak system instructions.
- **Behavior**: Evaluates tone/policy compliance and submits a `review_triage` draft to `/api/v1/agent/drafts`.

### 4.4 Unanswered Question Draft (`unanswered-question-draft.json`)
- **Trigger**: Hourly schedule (`Hourly Schedule`)
- **Security**: Fetches unanswered questions alongside authoritative catalog specifications and enforces Ground-Truth-Only prompting.
- **Behavior**: Drafts a helpful English customer reply and posts it to `/api/v1/agent/drafts`.

### 4.5 Nightly Sales Digest (`daily-digest-telegram.json`)
- **Trigger**: Daily schedule at `23:55 UTC`
- **Behavior**: Fetches aggregated metrics from `/api/v1/agent/reports/daily` and dispatches USD revenue, order counts, and category breakdown to Telegram.

### 4.6 Support Order Lookup Tool (`order-lookup-tool.json`)
- **Trigger**: Sub-workflow trigger (`executeWorkflowTrigger`)
- **Security**: Calls dual-factor protected `/api/v1/agent/orders/lookup` (order number + last 4 digits of phone or email) with timing equalization and lockout guards.
- **Behavior**: Generates a clear English customer response without leaking internal or unverified fields.

---

## 5. Importing Templates in n8n UI
1. Log in to your n8n instance.
2. Click **Add Workflow**.
3. Open the top-right menu (`...`) and select **Import from File...**.
4. Choose the target JSON file from `integrations/n8n/workflows/`.
5. Configure credentials/environment variables and toggle **Activate**.

---

## 6. Signature Troubleshooting & Verification
Run the built-in validation suite to confirm template schemas and HMAC signature verification match the Laravel backend:
```powershell
# Validate all workflow JSON structures and sandbox signature vectors
node scripts/validate-n8n-workflows.mjs

# Test standalone webhook signature vectors
node scripts/webhook-verify.mjs --test
```
If you encounter `Invalid webhook signature` or `Signature timestamp out of tolerance window`:
1. Confirm the n8n server clock is synchronized via NTP (UTC).
2. Verify `SHOP_WEBHOOK_SECRET` matches the active or rotating secret displayed in `/admin/integrations`.
