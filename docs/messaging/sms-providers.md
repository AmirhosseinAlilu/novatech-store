# SMS Gateways & Provider Integration Guide

## 1. Supported Providers

The platform architecture decouples application business logic from specific telecommunication providers through `App\Services\Messaging\Contracts\SmsGatewayInterface`.

| Gateway Driver | Class | Purpose | Typical Environment |
| :--- | :--- | :--- | :--- |
| `log` | `App\Services\Messaging\Gateways\LogSmsGateway` | Formats and writes SMS payloads to Laravel log channels with strict PII redaction. | Local development (`local`) |
| `null` | `App\Services\Messaging\Gateways\NullSmsGateway` | Safely consumes message dispatches without I/O; updates outbox row to `sent`. | Automated tests & CI (`testing`) |
| `kavenegar` | `App\Services\Messaging\Gateways\KavenegarSmsGateway` | Optional external REST SMS gateway adapter supporting Send and Verification Lookup endpoints. | Production & Staging (when enabled) |

---

## 2. Configuration (`config/messaging.php`)

```php
return [
    'sms' => [
        'default_provider' => env('SMS_PROVIDER', 'log'),
        'fallback_provider' => env('SMS_FALLBACK_PROVIDER', 'null'),
        'daily_cap' => (int) env('SMS_DAILY_CAP', 5000),
        'circuit_breaker' => [
            'failure_threshold' => 5,
            'cooldown_seconds' => 60,
        ],
    ],
    'providers' => [
        'kavenegar' => [
            'api_key' => env('KAVENEGAR_API_KEY'),
            'sender' => env('KAVENEGAR_SENDER', '10008663'),
            'timeout' => 5, // seconds
        ],
    ],
];
```

---

## 3. Provider Failover & Circuit Breaker

When the primary provider encounters consecutive network timeouts or 5xx server responses:
1. `KavenegarSmsGateway` records consecutive failure counts in Redis/Cache.
2. Upon reaching `failure_threshold` (default: 5), the circuit trips into `open` state for `cooldown_seconds` (60s).
3. Critical transactional messages (e.g., `order_paid`, `security_phone_changed`) automatically fail over to `fallback_provider` or alert store SREs.
4. Non-critical messages (marketing, stock alerts) pause gracefully without exhausting provider quotas.

---

## 4. Cost Controls & Segment Management

### Segment Counting
Standard GSM-7 encoding fits 160 characters per segment, while Unicode (UCS-2) SMS payloads use 70 characters per single-part segment (or 67 characters per segment for multi-part messages).

- `SmsTemplateRegistry::estimateSegments($body)` computes the exact segment count prior to dispatch.
- Every row in `sms_messages` records the calculated segment count and estimated carrier billing units (`cost_estimate`).
- Budget usage is tracked centrally in Redis key `sms_count:total:{YYYY-MM-DD}`. When the configured limit is reached, non-critical sends halt instantly.
