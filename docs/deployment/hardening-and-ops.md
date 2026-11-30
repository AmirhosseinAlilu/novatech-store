# Production Hardening & Operations Guide (Phase 14)

This document contains configuration snippets and operational procedures for deploying the hardened platform in production environments.

## 1. Web Server Security Headers & CSP

### Nginx Configuration (`/etc/nginx/conf.d/shop.conf`)
```nginx
# Security Headers
add_header X-Content-Type-Options "nosniff" always;
add_header X-Frame-Options "DENY" always;
add_header Referrer-Policy "strict-origin-when-cross-origin" always;
add_header Permissions-Policy "camera=(), microphone=(), geolocation=()" always;
add_header Strict-Transport-Security "max-age=15552000; includeSubDomains" always;

# Content Security Policy (Enforced mode)
add_header Content-Security-Policy "default-src 'self'; script-src 'self'; style-src 'self' 'unsafe-inline'; img-src 'self' data: blob: https://cdn.shop.test; font-src 'self'; connect-src 'self' https://api.shop.test; object-src 'none'; base-uri 'self'; frame-ancestors 'none'; report-uri /api/v1/csp-report;" always;

# Static Assets Caching (Vite hashed bundles & fonts)
location ~* \.(?:js|css|woff2|woff|ttf|svg|png|jpg|jpeg|webp|ico)$ {
    expires 1y;
    add_header Cache-Control "public, max-age=31536000, immutable";
    access_log off;
}

# SPA index.html - Short cache
location = /index.html {
    expires -1;
    add_header Cache-Control "no-cache, no-store, must-revalidate";
}

# Disallow direct PHP script execution in storage uploads directory
location ~* ^/storage/.*\.php$ {
    deny all;
    return 404;
}
```

### Apache Configuration (`.htaccess` / VirtualHost)
```apache
<IfModule mod_headers.c>
    Header always set X-Content-Type-Options "nosniff"
    Header always set X-Frame-Options "DENY"
    Header always set Referrer-Policy "strict-origin-when-cross-origin"
    Header always set Permissions-Policy "camera=(), microphone=(), geolocation=()"
    Header always set Strict-Transport-Security "max-age=15552000; includeSubDomains" env=HTTPS
    Header always set Content-Security-Policy "default-src 'self'; script-src 'self'; style-src 'self' 'unsafe-inline'; img-src 'self' data: blob:; font-src 'self'; connect-src 'self'; object-src 'none'; base-uri 'self'; frame-ancestors 'none'; report-uri /api/v1/csp-report;"
</IfModule>

# Block PHP execution in upload directory
<Directory "/path/to/storage/app/public">
    <FilesMatch "\.php$">
        Require all denied
    </FilesMatch>
</Directory>
```

---

## 2. Background Queue Worker (Supervisor)

Create `/etc/supervisor/conf.d/shop-worker.conf`:
```ini
[program:shop-worker]
process_name=%(program_name)s_%(process_num)02d
command=php /var/www/Shop/backend/artisan queue:work database --sleep=3 --tries=3 --max-time=3600 --timeout=90
autostart=true
autorestart=true
stopasgroup=true
killasgroup=true
user=www-data
numprocs=4
redirect_stderr=true
stdout_logfile=/var/www/Shop/backend/storage/logs/worker.log
stopwaitsecs=3600
```

---

## 3. Scheduled Maintenance Tasks (Cron)

Ensure the crontab for `www-data` has the Laravel scheduler heartbeat:
```cron
* * * * * cd /var/www/Shop/backend && php artisan schedule:run >> /dev/null 2>&1
```

Registered automated jobs in `routes/console.php`:
- `* * * * *` — `php artisan orders:expire-unpaid` (Cancels expired unpaid reservations).
- `0 0 * * *` — `php artisan carts:prune` (Prunes abandoned guest carts).
- `0 0 * * *` — `php artisan storage:prune-orphans` (Removes unreferenced files > 24h old).
- `0 0 * * *` — `php artisan sanctum:prune-expired --hours=24` (Purges expired personal access tokens).
- `0 0 * * *` — `php artisan model:prune` (Prunes soft-deleted or aged records).

---

## 4. Database Least-Privilege Access

For production operations, separate migration credentials from application runtime credentials:

```sql
-- Application runtime user (no DDL permissions)
CREATE USER 'shop_app'@'localhost' IDENTIFIED BY 'STRONG_SECRET_PASSWORD';
GRANT SELECT, INSERT, UPDATE, DELETE ON shop.* TO 'shop_app'@'localhost';

-- Migration / deploy user (DDL allowed)
CREATE USER 'shop_deploy'@'localhost' IDENTIFIED BY 'ANOTHER_STRONG_PASSWORD';
GRANT ALL PRIVILEGES ON shop.* TO 'shop_deploy'@'localhost';

FLUSH PRIVILEGES;
```

---

## 5. Log Rotation & Retention

Configure `/etc/logrotate.d/shop`:
```text
/var/www/Shop/backend/storage/logs/*.log {
    daily
    missingok
    rotate 30
    compress
    delaycompress
    notifempty
    create 0640 www-data www-data
}
```
Sensitive data is sanitized before write via `LogRedactor`.
