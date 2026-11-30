# Incident Runbook: Emergency Rollback

## 1. Trigger Conditions
- Critical business logic regression discovered immediately after release.
- Repeated HTTP 500 errors following a deployment.
- Widespread storefront or checkout disruption.

## 2. One-Line Rollback Command

```bash
sudo bash /var/www/shop/deploy/rollback.sh
```

## 3. Automated Script Actions
1. Atomically repoints `/var/www/shop/current` to the previous release under `releases/`.
2. Reloads PHP-FPM workers (`systemctl reload php8.2-fpm`).
3. Restarts Laravel queue workers to drop stale in-memory release code.
4. Verifies `/api/v1/health` and logs the rollback to `/var/log/shop/deploy.log`.

## 4. Post-Rollback Verification
1. Execute the post-deployment smoke suite:
   ```bash
   node /var/www/shop/current/scripts/smoke-test.mjs http://127.0.0.1
   ```
2. Capture error logs from the bad release for root-cause analysis:
   ```bash
   tail -n 100 /var/www/shop/shared/storage/logs/laravel-*.log
   ```
