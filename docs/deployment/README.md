# Production Deployment & Operations Guide

Primary reference for provisioning, operating, monitoring, and recovering NovaTech Store on Ubuntu 24.04 LTS.

---

## 1. Documentation Index

| Document | Scope |
|---|---|
| [Server Setup](./server-setup.md) | Provisioning Ubuntu 24.04, Nginx, PHP 8.2-FPM, MySQL 8, Fail2ban, and UFW |
| [Environment Variables](./environment-variables.md) | Auto-generated `.env` variable catalog with defaults and descriptions |
| [Payments & Mail Go-Live](./payments-go-live.md) | Configuring demo/live payment gateways, reconciliation, and SMTP DNS |
| [Deployment Rehearsal](./rehearsal.md) | Zero-downtime atomic symlink deploys, health gates, and rollbacks |
| [Backups & Disaster Recovery](./backups-and-dr.md) | Daily verified backups, GPG encryption, off-site sync, and binlog PITR |
| [Monitoring & Alerting](./monitoring.md) | Uptime probes, `ops:check`, and Webhook/Telegram alert routing |
| [Launch Checklist](./launch-checklist.md) | Pre-flight, T-24h, T-1h, and Go-Live sign-off checklist |
| [Incident Runbooks](./runbooks/) | Step-by-step response guides for disk, queue, payment, mail, TLS, and DB incidents |

---

## 2. Deployment Directory Structure (`deploy/`)

```text
deploy/
├── remote-deploy.sh          # Atomic release script with SHA-256 verification and health gate
├── rollback.sh               # Instant rollback to previous stable release
├── backup/
│   ├── backup.sh             # Daily mysqldump + scratch restore verification + metadata
│   └── restore-db.sh         # Safe database restore with mandatory confirmation flag
├── nginx/
│   ├── shop.conf             # Nginx TLS, immutable asset caching, CSP headers, and rate limits
│   ├── conf.d/shop-limits.conf # Per-IP rate-limiting zones
│   └── errors/               # Static English LTR maintenance and 50x error pages
├── php/
│   ├── php.ini               # Hardened production PHP directives
│   ├── pool.d/shop.conf      # Dedicated PHP-FPM Unix socket worker pool
│   └── required-extensions.txt # Required PHP extension list
├── mysql/
│   ├── shop.cnf              # MySQL 8 ACID & InnoDB performance configuration
│   └── grants.sql            # Least-privilege database roles and grants
├── systemd/
│   └── shop-queue@.service   # Systemd unit template for Laravel queue workers
├── cron/
│   └── shop                  # System cron schedule for backups, reconciliation, and pruning
├── logrotate/
│   └── shop                  # Log rotation and compression policy
└── fail2ban/
    └── jail.d/shop.conf      # SSH and Nginx intrusion prevention jails
```

---

## 3. Operations CLI Cheatsheet

### Local Packaging & CI Checks:
```bash
# Build immutable release archive
node scripts/package-release.mjs

# Verify production dist/ bundle security and size budgets
node scripts/check-dist.mjs

# Verify filename case sensitivity consistency
node scripts/check-case.mjs

# Run full monorepo verification suite
node scripts/verify.mjs --ci
```

### Server Operations:
```bash
# Strict environment validation
php artisan env:check --strict

# Full infrastructure health report
php artisan ops:check

# Non-leaking SMTP test
php artisan mail:test admin@example.com

# Reconcile pending payments older than 10 minutes
php artisan payments:reconcile --minutes=10

# Create initial administrator account
SHOP_ADMIN_PASSWORD="secure-password" php artisan shop:create-admin admin@example.com --promote --verified

# Seed clean production defaults
php artisan db:seed --class=ProductionSeeder --force

# Post-deployment HTTP smoke check
node scripts/smoke-test.mjs http://127.0.0.1
```
