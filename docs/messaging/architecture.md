# Architecture: Phone-First Identity, SMS Outbox & Messaging Engine

## 1. Overview & Core Philosophy

In mobile-first e-commerce, mobile phone numbers provide a fast passwordless authentication option alongside email credentials. Customers can authenticate seamlessly via SMS OTP without remembering complex passwords.

Phase 18 introduces a production-ready, consent-aware, phone-first identity system coupled with an enterprise-grade transactional and automated messaging engine.

---

## 2. Phone-First Identity Model

### Database Schema Updates (`users`)
- `email`: Made nullable. Customers can register and operate entirely with a verified mobile number.
- `password`: Made nullable. Customers who authenticate via OTP do not require a static password.
- `verified_phone`: Normalized canonical phone format (via `PhoneNumber`). Set only upon cryptographically verified proof of possession.
- `phone_verified_at`: Timestamp indicating when the current phone was verified.
- Unique index on `verified_phone` prevents account collision or multi-account registration with the same phone.

### Credential Evolution & Hybrid Auth
An account can seamlessly transition between authentication modes:
1. **Phone-only**: Registered via OTP; authenticates via OTP.
2. **Hybrid (Phone + Email/Password)**: Customer adds email and password in account settings (requires OTP confirmation). Can log in with either OTP or password.
3. **Password-only**: Legacy accounts or staff accounts. Can add a verified phone through step-up verification.

---

## 3. Privacy Hashing & PII Minimization

To comply with data protection regulations and minimize leak exposure in backups and audit logs:
- **`phone_hash`**: `hash_hmac('sha256', "phone:{$national}", $secret)`. Used for high-throughput indexed lookups across `otp_challenges`, `stock_alerts`, `message_suppressions`, and `sms_messages` without indexing plaintext phone numbers.
- **`recipient_masked`**: Stored for human staff inspection (e.g. `0912***4567`). Plaintext phone numbers are never stored in outbox tables or persisted in application logs.
- **OTP Code Protection**: The generated 6-digit OTP code is hashed with HMAC-SHA256 immediately upon generation. Plaintext codes never appear in logs, error envelopes, or database rows.

---

## 4. SMS Outbox & Job Pipeline

```
  [Initiator] (Auth / Notification / Scheduled Command)
       │
       ▼
 ┌──────────────────────────────────────────────┐
 │             MarketingSendGuard               │  (6 Gates: Kill Switch, Daily Cap,
 │  inspect(channel, purpose, recipient, user)  │   Suppression, Consent, Frequency, Quiet Hours)
 └──────────────────────┬───────────────────────┘
                        │ Allowed
                        ▼
 ┌──────────────────────────────────────────────┐
 │                  SmsSender                   │
 │   - Estimates segments                       │
 │   - Renders template via SmsTemplateRegistry │
 │   - Writes immutable row to sms_messages     │
 └──────────────────────┬───────────────────────┘
                        │ Dispatches
                        ▼
 ┌──────────────────────────────────────────────┐
 │                 SendSmsJob                   │  (Queue: 'sms', Backoff: 10s, 60s, 300s)
 │   Executes SmsGatewayInterface               │
 └──────────────────────┬───────────────────────┘
                        │
       ┌────────────────┼────────────────┐
       ▼                ▼                ▼
┌──────────────┐ ┌──────────────┐ ┌──────────────┐
│ LogSmsGateway│ │NullSmsGateway│ │  Kavenegar   │
│  (Local Dev) │ │  (Unit/CI)   │ │ (Production) │
└──────────────┘ └──────────────┘ └──────────────┘
```

### Idempotency & Deduplication
Every outgoing message carries a deterministic `dedupe_key` (e.g., `order_paid:{order_id}`, `abandoned_cart:{cart_id}:{date}`). If a webhook or job replays, the unique database constraint intercepts the duplicate and returns the existing outbox record safely.

---

## 5. MarketingSendGuard (The 6 Gates)

Every non-transactional or automated message must pass all 6 inspection gates:
1. **Global Kill Switch**: If `messaging.sms.enabled` is `false`, execution immediately aborts (`skipped_disabled`).
2. **Daily Budget Cap**: Total SMS sent today cannot exceed `messaging.sms.daily_cap` (`skipped_budget`).
3. **Suppression Check**: If recipient hash exists in `message_suppressions`, message is discarded (`suppressed`).
4. **Explicit Consent**: For promotional/marketing messages, explicit opt-in in `communication_preferences` is strictly required (`consent_missing`).
5. **Frequency Limit**: No customer may receive more than 1 automated marketing message per 7 days (`frequency_limit_exceeded`).
6. **Quiet Hours**: Between 21:00 and 09:00 (`APP_DISPLAY_TIMEZONE`), promotional messages are delayed until 09:05 the next morning.

---

## 6. Threat Modeling & Abuse Defenses

| Threat | Defense Mechanism |
| :--- | :--- |
| **SMS-Bombing** | Rate limiter: max 1 request / 2 minutes, max 5 / hour, max 10 / day per phone; global IP throttle 10 / min. |
| **OTP Brute-Force** | Strict progressive lockout: 5 invalid attempts burns challenge, locks phone for 15 minutes. |
| **Phone Enumeration** | Timing equalization (dummy hash verification delay ~150ms) and uniform JSON responses. |
| **Concurrency Race** | `lockForUpdate` database transaction with atomic single-row conditional update (`consumed_at IS NULL`). |
| **Stale / Replay Attack** | Challenges expire after 120 seconds; single-use atomic consumption prevents replay. |
