# Deployment Rehearsal & Atomic Release Guide

This document describes zero-downtime atomic symlink deployments, automated health gates, and instant rollback procedures.

---

## 1. Server Directory Layout

Production releases under `/var/www/shop` follow a shared-storage symlink layout:

```text
/var/www/shop/
├── .env                                 # Production secrets file (never committed)
├── current -> releases/20261028120000   # Active release symlink
├── releases/                            # Retains the 5 most recent releases
│   ├── 20261028110000/
│   └── 20261028120000/
│       ├── .env -> /var/www/shop/.env
│       ├── storage -> /var/www/shop/shared/storage
│       ├── public/
│       │   └── storage -> /var/www/shop/shared/storage/app/public
│       └── ...
├── shared/                              # Persistent state across releases
│   └── storage/
│       ├── app/public/                  # Product/review/return uploaded media
│       ├── framework/                   # Sessions, views, and compiled caches
│       └── logs/                        # Application and security logs
└── deploy/                              # Deployment helper scripts
    ├── remote-deploy.sh
    └── rollback.sh
```

---

## 2. Deployment Rehearsal Steps

### Step 1: Package Immutable Release Artifact
On CI or your local build machine:
```bash
node scripts/package-release.mjs
```
Produces in `dist/`:
- `shop-<version>.tar.gz`
- `shop-<version>.tar.gz.sha256`

### Step 2: Upload Artifact & Checksum
```bash
scp dist/shop-1.0.0.tar.gz* user@shop.example.com:/tmp/
```

### Step 3: Execute Atomic Deployment
On the target Linux server:
```bash
sudo bash /var/www/shop/deploy/remote-deploy.sh /tmp/shop-1.0.0.tar.gz
```

**Automated deployment sequence:**
1. Verify package SHA-256 checksum.
2. Extract release into a timestamped directory under `releases/`.
3. Link `.env` and `shared/storage/`.
4. Enforce ownership (`www-data`) and permissions (`644` files / `755` directories).
5. Run strict environment check (`php artisan env:check --strict`).
6. Lint pending migrations for unsafe operations (`php artisan migrations:lint`).
7. Apply database migrations (`php artisan migrate --force`).
8. Warm Laravel config, route, and view caches (`config:cache`, `route:cache`, `view:cache`).
9. Atomically swap `current` symlink via `mv -Tf`.
10. Gracefully reload PHP-FPM (`systemctl reload php8.2-fpm`) and restart queue workers.
11. Probe `/api/v1/health` (up to 10 retries); automatically roll back if unhealthy.
12. Prune releases beyond the latest 5 versions.

---

## 3. Post-Deployment Smoke Test

```bash
node scripts/smoke-test.mjs http://127.0.0.1
```

Checks verified:
- [x] SPA HTML shell loads with `#root` mount element
- [x] Health check endpoint (`/api/v1/health`) returns `{"status":"ok"}`
- [x] Public categories and product catalog endpoints answer `200`
- [x] `robots.txt` and `sitemap.xml` are served cleanly
- [x] Missing static assets return `404` rather than SPA HTML fallback
- [x] Security headers (`X-Content-Type-Options: nosniff`, etc.) are present

---

## 4. Rollback Procedures

### Automatic Rollback (Health Gate Failure)
If the newly deployed release fails `/api/v1/health`:
- `remote-deploy.sh` logs a critical failure to `/var/log/shop/deploy.log`.
- `rollback.sh` automatically restores `current` to the previous release.

### Manual Rollback
```bash
sudo bash /var/www/shop/deploy/rollback.sh
```
This script immediately points `/var/www/shop/current` back to the prior release, reloads PHP-FPM and queue workers, and re-verifies health.
