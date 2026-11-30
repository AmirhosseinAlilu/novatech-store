# Production Monitoring & Alerting Guide

This document details health checks, service monitoring layers, and automated operational alerting for NovaTech Store.

---

## 1. Monitoring Layers

Observability covers four independent infrastructure and application tiers:

```text
┌────────────────────────────────────────────────────────┐
│ Layer 1: External Synthetic Uptime Probes              │
│ - External HTTPS availability from outside the host    │
└──────────────────────────┬─────────────────────────────┘
                           │
┌──────────────────────────▼─────────────────────────────┐
│ Layer 2: Host & OS Resource Metrics                    │
│ - CPU, RAM, Disk Space, Network, Load Average          │
└──────────────────────────┬─────────────────────────────┘
                           │
┌──────────────────────────▼─────────────────────────────┐
│ Layer 3: Service & Dependency Health                   │
│ - PHP-FPM, MySQL, Nginx, Queue Workers, Meilisearch    │
└──────────────────────────┬─────────────────────────────┘
                           │
┌──────────────────────────▼─────────────────────────────┐
│ Layer 4: Application & Business Anomaly Monitoring     │
│ - Payment reconciliation, failed jobs, backups, logs   │
└────────────────────────────────────────────────────────┘
```

---

## 2. External Uptime Probes

Configure an external monitor (e.g., **Uptime Kuma**, **Better Stack**, or **StatusCake**):

| Endpoint | Frequency | Success Criteria | Alert Priority |
|---|---|---|---|
| `https://shop.example.com/api/v1/health` | Every 60s | HTTP 200 and `{"status":"ok"}` | P1 (Critical) |
| `https://shop.example.com/` | Every 60s | HTTP 200 containing `#root` container | P1 (Critical) |
| `https://shop.example.com/api/v1/categories` | Every 5m | HTTP 200 and valid JSON envelope | P2 (High) |

---

## 3. Automated Infrastructure Health Command (`ops:check`)

Run `php artisan ops:check` to validate database, cache, storage, queue, search, and backup status in one check:

```bash
php artisan ops:check
```

### Sample Terminal Output:
```text
=== Shop Infrastructure Ops Check: HEALTHY (2026-10-28T07:15:00+00:00) ===
+------------+--------+-----------------------------------------------------+---------+
| Component  | Status | Message                                             | Metric  |
+------------+--------+-----------------------------------------------------+---------+
| database   | OK     | Connection established and read query verified.     | 1.82 ms |
| cache      | OK     | Write, read, and delete verified.                   | 0.94 ms |
| disk_space | OK     | 38.45 GB free of 49.12 GB (78.3% available).        | -       |
| queue      | OK     | 0 pending jobs, 0 failed jobs in past 24h.          | -       |
| backup     | OK     | Latest backup is verified and fresh.                | -       |
+------------+--------+-----------------------------------------------------+---------+
```

### JSON Mode for Automation / Prometheus Collectors:
```bash
php artisan ops:check --json
```

---

## 4. Real-Time Alerting (`AlertNotifier`)

`App\Services\Alerts\AlertNotifier` supports severity levels (`info`, `warning`, `critical`, `emergency`).

### Channel 1: Webhook (Discord / Slack / Mattermost)
In `.env`:
```env
ALERT_CHANNEL=webhook
ALERT_WEBHOOK_URL=https://discord.com/api/webhooks/...
ALERT_THROTTLE_MINUTES=15
```

### Channel 2: Telegram Bot
In `.env`:
```env
ALERT_CHANNEL=telegram
ALERT_TELEGRAM_BOT_TOKEN=123456789:ABCdefGhIJKlmNoPQRsTUVwxyZ
ALERT_TELEGRAM_CHAT_ID=-1001234567890
ALERT_THROTTLE_MINUTES=15
```

> [!NOTE]
> Built-in **Alert Throttling** suppresses duplicate notifications within `ALERT_THROTTLE_MINUTES` (default 15 minutes) to prevent alert fatigue.

---

## 5. Alert Thresholds

- **CPU**: > 85% sustained for 5 minutes.
- **Memory (RAM)**: > 90% utilization with active swap churn.
- **Disk Space**: Free space < 15% or < 2 GB.
- **Queue Backlog**: > 500 pending jobs or > 10 failed jobs within 24 hours.
- **Backup Age**: No verified backup completed within the last 26 hours.
- **TLS Certificate**: < 14 days remaining before expiration.
