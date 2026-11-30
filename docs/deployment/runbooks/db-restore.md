# Incident Runbook: Emergency Database Restore

## 1. Trigger Conditions
- Accidental table or row deletion (e.g., mistyped `migrate:fresh` or `DROP TABLE`).
- Disk corruption or InnoDB storage damage.
- Data corruption requiring rollback to a verified snapshot.

## 2. Prerequisites
1. Verified backup archive in `/var/backups/shop/` or downloaded from off-site object storage (`rclone` / S3).
2. Active MySQL service and healthy `mysqld` process.
3. Operator GPG private key (when backup encryption is enabled).

## 3. Step-by-Step Recovery

### Step 1: Enable Maintenance Mode
```bash
sudo -u www-data php /var/www/shop/current/artisan down --render="deploy.nginx.errors.maintenance" --retry=60
```

### Step 2: Run Restore Script
```bash
sudo bash /var/www/shop/deploy/backup/restore-db.sh /var/backups/shop/shop-db-YYYYMMDDHHMMSS.sql.gz --confirm=RESTORE_SHOP_DATABASE
```

### Step 3: Verify Data & Service Integrity
```bash
sudo -u www-data php /var/www/shop/current/artisan ops:check
```

### Step 4: Exit Maintenance Mode
```bash
sudo -u www-data php /var/www/shop/current/artisan up
```

### Step 5: Execute Smoke Checks
```bash
node /var/www/shop/current/scripts/smoke-test.mjs http://127.0.0.1
```
