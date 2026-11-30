# Production Launch Checklist

This checklist defines all pre-launch validation tasks, owner actions, and Go-Live verification steps.

---

## 1. Owner Action Items

The following steps involve credentials and domain ownership and must be executed directly by the business owner/operator:

| # | Action Item | Details |
|---|---|---|
| 1 | Domain & DNS Configuration | Configure `A` and `AAAA` records pointing to the Linux host IP |
| 2 | Production Payment Merchant Account | Configure live payment gateway credentials (or enable Demo Mode for portfolio showcase) |
| 3 | Transactional SMTP Service | Provision SMTP provider and configure `SPF` / `DKIM` / `DMARC` DNS records |
| 4 | Production `.env` Secrets | Generate strong `APP_KEY` and unique 32-character database passwords |
| 5 | Create Initial Super Admin | Run `php artisan shop:create-admin` with a hardened password |

---

## 2. Launch Timeline

### A. T - 7 Days
- [ ] Provision Ubuntu 24.04 LTS host per `docs/deployment/server-setup.md`.
- [ ] Install required stack packages (PHP 8.2, Nginx, MySQL 8, Fail2ban, UFW).
- [ ] Configure least-privilege database user grants (`deploy/mysql/grants.sql`).
- [ ] Issue TLS certificate with Certbot / Let's Encrypt.
- [ ] Complete staging deployment rehearsal (`docs/deployment/rehearsal.md`).

### B. T - 24 Hours
- [ ] Populate `/var/www/shop/.env` with verified production secrets.
- [ ] Run strict environment validation:
  ```bash
  php artisan env:check --strict
  ```
- [ ] Seed baseline roles and production defaults without sample demo orders:
  ```bash
  php artisan db:seed --class=ProductionSeeder --force
  ```
- [ ] Create the primary administrator account:
  ```bash
  SHOP_ADMIN_PASSWORD="super-strong-password" php artisan shop:create-admin admin@example.com --promote --verified
  ```
- [ ] Verify outbound transactional email delivery:
  ```bash
  php artisan mail:test admin@example.com
  ```

### C. T - 1 Hour
- [ ] Take a clean pre-launch manual database snapshot:
  ```bash
  sudo bash /var/www/shop/deploy/backup/backup.sh
  ```
- [ ] Confirm scheduled cron jobs (`/etc/cron.d/shop`).
- [ ] Check active queue workers (`systemctl status "shop-queue@*"`).
- [ ] Run infrastructure checks and HTTP smoke suite:
  ```bash
  php artisan ops:check
  node scripts/smoke-test.mjs http://127.0.0.1
  ```

### D. T - 0 / Go-Live
- [ ] Verify production gateway setting in `.env` (`PAYMENT_DEFAULT_GATEWAY=...`, `DEMO_MODE=false` for live store or `true` for portfolio preview).
- [ ] Rebuild optimized Laravel config cache:
  ```bash
  php artisan config:cache
  ```
- [ ] Execute an end-to-end `$1.00` live verification order.
- [ ] Confirm status transitions to `paid`, stock decrements atomically, and invoice email arrives.
- [ ] Open public traffic and announce Go-Live.

### E. T + 1 Hour & T + 24 Hours Monitoring
- [ ] Inspect error logs (`tail -f /var/www/shop/shared/storage/logs/laravel-*.log`).
- [ ] Inspect security logs (`tail -f /var/www/shop/shared/storage/logs/security-*.log`).
- [ ] Monitor CPU, memory, and disk utilization.
- [ ] Confirm the first automated nightly backup completes cleanly at 03:00 AM.
