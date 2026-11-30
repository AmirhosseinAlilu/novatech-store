# Regulatory Compliance & Consent Management

## 1. Opt-Out & Messaging Compliance

All automated SMS and email notifications follow explicit opt-out and carrier compliance rules:
1. **Clear Sender Identity**: All promotional and transactional messages must originate from an authorized sender identity/number.
2. **Mandatory Opt-Out Instruction**: Every automated marketing message concludes with a clear unsubscribe keyword (`Reply STOP to unsubscribe`) and one-click unsubscribe link.
3. **Suppression Enforcement**: When a subscriber replies `STOP` (or legacy carrier opt-out keywords) or clicks an unsubscribe link, no further promotional messages are sent to that destination.

---

## 2. Inbound STOP Webhook (`/api/v1/webhooks/sms/inbound/{provider}/{secret}`)

When an incoming message arrives at the SMS provider webhook:
1. Provider calls the authenticated inbound webhook endpoint with HMAC signature / URL secret.
2. Controller normalizes incoming text (`STOP`, `UNSUBSCRIBE`, `CANCEL`, `11`, and legacy opt-out keywords).
3. If an opt-out intent is recognized:
   - Computes canonical `recipient_hash`.
   - Inserts immutable suppression entry into `message_suppressions` (`reason: 'inbound_stop'`).
   - Synchronizes `communication_preferences` setting `granted = false` for the matching user.
   - Audit logs the event with timestamp and source.

---

## 3. RFC 8058 One-Click List-Unsubscribe & Web Unsubscribe

### URL Architecture
Every promotional email or SMS link contains an HMAC-SHA256 signed unsubscribe token:
```
https://shop.example.com/unsubscribe/{token}
```
The token encodes:
- `recipient_hash`: Identifies the subscriber without exposing plaintext PII in URL paths.
- `channel`: `sms` or `email`.
- `expires_at`: 30-day token expiration.
- `signature`: HMAC-SHA256 computed with application messaging key.

### RFC 8058 Direct POST
- `POST /api/v1/unsubscribe/{token}/one-click`:
  Allows email clients and programmatic user agents to execute one-click unsubscribe without human page interaction or captcha friction. Returns HTTP 200 with JSON confirmation.

---

## 4. Immutable Consent Ledger (`communication_consents`)

All customer consent transactions (grants, revocations, terms updates) are recorded in an append-only ledger:
- `user_id`: Reference to user (nullable for guests).
- `channel`: `sms` | `email`.
- `purpose`: `marketing` | `transactional` | `security`.
- `action`: `grant` | `revoke`.
- `source`: `checkout_checkbox`, `registration`, `profile_toggle`, `inbound_sms`, `unsubscribe_link`.
- `ip_address`: IPv4/IPv6 client IP.
- `user_agent`: Browser/Client User-Agent string.
- `recorded_at`: Timestamp.

Ledger rows are immutable: updates and deletes are strictly prohibited by database constraints and software invariant checks.
