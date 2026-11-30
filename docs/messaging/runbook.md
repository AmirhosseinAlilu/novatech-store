# Operations Runbook: SMS & Messaging Management

## 1. Emergency Kill Switch

In the event of an upstream carrier loop, compromised API credentials, massive SMS-bombing incident, or billing anomaly:

### Activate Kill Switch (Immediate Halt)
- **Via Admin UI**: Navigate to `/admin/messaging` -> Click **"Pause Gateway (Emergency Kill Switch)"**.
- **Via Artisan CLI**:
  ```bash
  php artisan tinker --execute="\App\Services\Settings\SettingService::set('messaging.sms.enabled', false);"
  ```
- **Effect**: All outgoing SMS dispatches (OTP, transactional, marketing) are immediately halted. Message attempts are recorded in `sms_messages` with status `skipped_disabled`.

### Deactivate Kill Switch (Resume Normal Operations)
- **Via Admin UI**: Navigate to `/admin/messaging` -> Click **"Re-enable Gateway"**.
- **Via Artisan CLI**:
  ```bash
  php artisan tinker --execute="\App\Services\Settings\SettingService::set('messaging.sms.enabled', true);"
  ```

---

## 2. Daily Budget Cap Alerts & Adjustment

When the store reaches 80% or 100% of the daily SMS budget limit:
- Status transitions to `skipped_budget` for non-critical sends.
- SRE / Admin receives an alert via `ops:check`.

### Temporarily Increase Daily Cap
```bash
php artisan tinker --execute="\App\Services\Settings\SettingService::set('messaging.sms.daily_cap', 10000);"
```

### Inspect Current Daily Counts
```bash
php artisan sms:status
```
Output displays:
- Total sent today vs daily budget cap
- OTP count vs OTP daily limit
- Current queue backlog
- Failure and suppression statistics

---

## 3. Data Retention & Pruning

To keep tables performant and respect data minimization principles:
- Scheduled daily cron runs:
  ```bash
  php artisan messaging:prune
  ```
- **Retained**:
  - `communication_consents`: Kept permanently (immutable legal audit ledger).
  - `message_suppressions`: Kept permanently (prevents re-sending to opted-out users).
- **Pruned**:
  - `otp_challenges`: Expired or consumed challenges older than 48 hours are permanently purged.
  - `sms_messages`: Outbox logs older than 90 days are archived or pruned.

---

## 4. Unlinking Compromised Phone Numbers

If a customer's phone is recycled, lost, or compromised:
1. Ensure the user has an active email and password configured.
2. An administrator with `messaging.manage` permission visits customer profile or runs:
   ```bash
   php artisan tinker --execute="\$user = \App\Models\User::find(123); \$user->update(['verified_phone' => null, 'phone_verified_at' => null]);"
   ```
3. Audit trail records `user.phone_unlinked` with staff identity and rationale.
