# Backups & Disaster Recovery

This guide outlines the database and media backup strategy, automated restore verification, and disaster recovery (DR) procedures for NovaTech Store.

---

## 1. Recovery Objectives (RPO & RTO)

| Metric | Target | Mechanism |
|---|---|---|
| **RPO (Max Data Loss Window)** | < 5 minutes | Daily backups + MySQL Binary Logs (Binlog PITR) retained for 7 days |
| **RTO (Recovery Time Objective)** | < 15 minutes | Scripted restoration via `restore-db.sh` and automated cache warmup |

---

## 2. Daily Automated Backup Cycle

`deploy/backup/backup.sh` runs daily at 03:00 via system cron (`/etc/cron.d/shop`):

```bash
0 3 * * * root /var/www/shop/deploy/backup/backup.sh >> /var/log/shop/backup.log 2>&1
```

### Script Workflow:
1. **Non-locking Consistent Dump**:
   - Executes `mysqldump --single-transaction` (ACID isolation on InnoDB without blocking active storefront transactions).
   - Includes routines, triggers, and events (`--routines --triggers --events`).
2. **Maximum Compression & File Permissions**: Compresses output with `gzip -9` and enforces `chmod 600`.
3. **Scratch Restore Verification Gate**:
   - Creates a temporary `shop_restore_test` database.
   - Restores the compressed dump into the scratch database and verifies `TABLE_COUNT`.
   - Drops the temporary schema after structural verification passes.
4. **Asymmetric GPG Encryption**:
   - When `BACKUP_GPG_RECIPIENT` is configured in `/etc/shop/backup.env`, archives are encrypted with the operator's public key (`.gpg`).
5. **Off-site Replication**:
   - Syncs encrypted archives via `rclone` to an off-site S3-compatible bucket (`BACKUP_RCLONE_REMOTE`).
6. **Metadata Tracking (`backup-status.json`)**:
   ```json
   {
     "timestamp": "2026-10-28T03:00:00Z",
     "filename": "shop-db-20261028030000.sql.gz.gpg",
     "size_bytes": 4518290,
     "sha256": "4f53cda18c2baa...",
     "restore_verified": true,
     "verified_at": "2026-10-28T03:02:15Z",
     "tables_count": 38,
     "offsite_synced": true,
     "duration_seconds": 42
   }
   ```
7. **Retention Policy**: Retains the latest 7 local copies under `/var/backups/shop/`.

---

## 3. Database Restoration Runbook

### Scenario 1: Restore Latest Verified Backup

In case of hardware failure or full rollback to the 03:00 AM snapshot:

```bash
sudo bash /var/www/shop/deploy/backup/restore-db.sh /var/backups/shop/shop-db-YYYYMMDDHHMMSS.sql.gz.gpg --confirm=RESTORE_SHOP_DATABASE
```

The script automatically:
1. Validates the mandatory safety flag `--confirm=RESTORE_SHOP_DATABASE`.
2. Decrypts `.gpg` archives using the operator's private key.
3. Checks gzip archive integrity (`gzip -t`).
4. Recreates the `shop` schema and streams the SQL dump.
5. Prints restored table count.
6. Rebuilds framework configuration caches (`cache:clear`, `config:cache`).

---

### Scenario 2: Point-In-Time Recovery (PITR)

To recover up to an exact timestamp (e.g., `14:29:59 UTC`) prior to accidental data deletion:

1. **Restore the daily base snapshot**:
   ```bash
   sudo bash /var/www/shop/deploy/backup/restore-db.sh /var/backups/shop/shop-db-YYYYMMDD030000.sql.gz --confirm=RESTORE_SHOP_DATABASE
   ```
2. **Replay binary log events up to the incident timestamp**:
   ```bash
   # Locate today's binary logs
   ls -la /var/log/mysql/mysql-bin.*

   # Replay statements before 14:30:00
   mysqlbinlog --stop-datetime="2026-10-28 14:29:59" /var/log/mysql/mysql-bin.000* | mysql -u root -p shop
   ```
3. All committed orders and state changes prior to `14:29:59` are preserved cleanly.

---

## 4. Media & Uploaded Files Backups

Product images, review photos, and return evidence uploads are stored in `/var/www/shop/shared/storage/app/public`.

Daily off-site media sync command:
```bash
rclone sync /var/www/shop/shared/storage/app/public remote-backup:shop-media/ --fast-list
```

---

## 5. Quarterly Disaster Recovery Drills

- Once per quarter, restore the latest backup archive into an isolated scratch staging VM and run `node scripts/smoke-test.mjs`.
- Document drill results and actual RTO/RPO timings in operational logs.
