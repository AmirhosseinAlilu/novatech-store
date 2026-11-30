# Incident Runbook: Server Disk Full

## 1. Symptoms & Alerts
- `No space left on device` errors in Laravel logs or MySQL.
- Release deployment failing during archive extraction or migrations.
- Infrastructure monitor alert showing > 90% disk usage (`free_percent < 10%`).

## 2. Triage & Diagnostics

1. **Check Partition Usage**:
   ```bash
   df -h /
   ```
2. **Locate Largest Directories**:
   ```bash
   du -sh /var/log/* /var/backups/* /var/www/shop/releases/* /var/www/shop/shared/storage/logs/* 2>/dev/null | sort -hr | head -n 15
   ```

## 3. Immediate Remediation

### A. Prune Old Releases Beyond Latest 5
```bash
cd /var/www/shop/releases
ls -dt /var/www/shop/releases/* | tail -n +6 | xargs -r rm -rf
```

### B. Purge Old Rotated Application Logs
```bash
find /var/www/shop/shared/storage/logs/ -name "laravel-*.log" -mtime +14 -delete
find /var/www/shop/shared/storage/logs/ -name "shop-*.log" -mtime +30 -delete
```

### C. Shrink Systemd Journal Logs
```bash
sudo journalctl --vacuum-time=3d
```

### D. Remove Local Backups Older Than 7 Days (Once Verified Off-Site)
```bash
find /var/backups/shop/ -name "shop-db-*.sql.gz*" -mtime +7 -delete
```
