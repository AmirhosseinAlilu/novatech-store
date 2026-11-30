# Incident Runbook: Queue Backlog & Worker Failures

## 1. Symptoms & Alerts
- Delays in order confirmation emails or customer notifications.
- `php artisan ops:check` reports > 500 pending jobs (`pending_jobs > 500`).
- Rising record counts in the `failed_jobs` table.

## 2. Triage & Diagnostics

1. **Inspect Pending Queue Depth**:
   ```bash
   php artisan queue:monitor default --max=100
   ```
2. **Check Worker Status in Systemd**:
   ```bash
   systemctl status "shop-queue@*"
   ```
3. **Review Failed Jobs**:
   ```bash
   php artisan queue:failed
   ```

## 3. Mitigation Steps

### A. Restart Queue Workers
```bash
sudo systemctl restart "shop-queue@*"
# or gracefully reload via Artisan
sudo -u www-data php /var/www/shop/current/artisan queue:restart
```

### B. Scale Out Additional Worker Processes
```bash
sudo systemctl enable --now shop-queue@3.service
sudo systemctl enable --now shop-queue@4.service
```

### C. Retry or Prune Failed Jobs
After fixing the root cause (e.g., SMTP or gateway outage):
```bash
# Retry all failed jobs
php artisan queue:retry all

# Or remove an unrecoverable job by ID
php artisan queue:forget <id>
```
