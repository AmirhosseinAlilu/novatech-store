#!/usr/bin/env bash
# ==============================================================================
# Shop — Production Automated Database Backup & Restore Verification
# Runs daily via cron on Ubuntu 24.04 VPS
# ==============================================================================
set -euo pipefail

BACKUP_DIR="/var/backups/shop"
STATUS_FILE="${BACKUP_DIR}/backup-status.json"
LOG_DIR="/var/log/shop"
LOG_FILE="${LOG_DIR}/backup.log"

mkdir -p "${BACKUP_DIR}" "${LOG_DIR}"

log() {
    local msg="[$(date -u +'%Y-%m-%dT%H:%M:%SZ')] [BACKUP] $*"
    echo "${msg}"
    echo "${msg}" >> "${LOG_FILE}"
}

fail() {
    local msg="[$(date -u +'%Y-%m-%dT%H:%M:%SZ')] [BACKUP ERROR] $*"
    echo "${msg}" >&2
    echo "${msg}" >> "${LOG_FILE}"
    exit 1
}

# Load optional backup configuration overrides if present
if [[ -f "/etc/shop/backup.env" ]]; then
    # shellcheck disable=SC1091
    source "/etc/shop/backup.env"
fi

DB_HOST="${DB_HOST:-127.0.0.1}"
DB_PORT="${DB_PORT:-3306}"
DB_NAME="${DB_NAME:-shop}"
DB_USER="${BACKUP_DB_USER:-shop_backup}"
DB_PASS="${BACKUP_DB_PASS:-}"

RESTORE_TEST_DB="${RESTORE_TEST_DB:-shop_restore_test}"
RESTORE_TEST_USER="${RESTORE_TEST_USER:-shop_restore_test}"
RESTORE_TEST_PASS="${RESTORE_TEST_PASS:-}"

GPG_RECIPIENT="${BACKUP_GPG_RECIPIENT:-}"
RCLONE_REMOTE="${BACKUP_RCLONE_REMOTE:-}"
RETENTION_DAYS="${BACKUP_RETENTION_DAYS:-7}"

STARTED_AT="$(date -u +'%s')"
TIMESTAMP="$(date -u +'%Y%m%d%H%M%S')"
BACKUP_FILENAME="shop-db-${TIMESTAMP}.sql.gz"
BACKUP_PATH="${BACKUP_DIR}/${BACKUP_FILENAME}"

log "Starting database backup for '${DB_NAME}'..."

# Dump MySQL database
DUMP_CMD=(
    mysqldump
    "--host=${DB_HOST}"
    "--port=${DB_PORT}"
    "--user=${DB_USER}"
    "--single-transaction"
    "--quick"
    "--routines"
    "--triggers"
    "--events"
    "--hex-blob"
    "--set-gtid-purged=OFF"
    "${DB_NAME}"
)

if [[ -n "${DB_PASS}" ]]; then
    DUMP_CMD+=("--password=${DB_PASS}")
fi

"${DUMP_CMD[@]}" | gzip -9 > "${BACKUP_PATH}" || fail "mysqldump or gzip failed!"
chmod 600 "${BACKUP_PATH}"

BACKUP_SIZE="$(stat -c%s "${BACKUP_PATH}" 2>/dev/null || stat -f%z "${BACKUP_PATH}")"
BACKUP_SHA256="$(sha256sum "${BACKUP_PATH}" | awk '{print $1}')"

log "Backup dump completed: ${BACKUP_FILENAME} (${BACKUP_SIZE} bytes, sha256: ${BACKUP_SHA256})"

# Restore Verification Gate (Integrity rehearsal into scratch database)
log "Verifying backup integrity in scratch database '${RESTORE_TEST_DB}'..."
RESTORE_VERIFIED="false"
TABLE_COUNT="0"

MYSQL_RESTORE_CMD=(
    mysql
    "--host=${DB_HOST}"
    "--port=${DB_PORT}"
    "--user=${RESTORE_TEST_USER}"
)
if [[ -n "${RESTORE_TEST_PASS}" ]]; then
    MYSQL_RESTORE_CMD+=("--password=${RESTORE_TEST_PASS}")
fi

# Recreate scratch database and import
if "${MYSQL_RESTORE_CMD[@]}" -e "DROP DATABASE IF EXISTS \`${RESTORE_TEST_DB}\`; CREATE DATABASE \`${RESTORE_TEST_DB}\` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;" 2>/dev/null; then
    MYSQL_IMPORT_CMD=("${MYSQL_RESTORE_CMD[@]}" "${RESTORE_TEST_DB}")
    if zcat "${BACKUP_PATH}" | "${MYSQL_IMPORT_CMD[@]}" 2>/dev/null; then
        # Check table count and critical tables
        TABLE_COUNT="$("${MYSQL_RESTORE_CMD[@]}" -N -e "SELECT count(*) FROM information_schema.tables WHERE table_schema='${RESTORE_TEST_DB}';")"
        if [[ "${TABLE_COUNT}" -gt 0 ]]; then
            RESTORE_VERIFIED="true"
            log "Scratch restore verified successfully! Tables restored: ${TABLE_COUNT}"
        else
            log "WARNING: Restore completed but table count is 0!"
        fi
        # Clean up scratch database
        "${MYSQL_RESTORE_CMD[@]}" -e "DROP DATABASE IF EXISTS \`${RESTORE_TEST_DB}\`;" 2>/dev/null || true
    else
        log "WARNING: Failed to import backup into scratch database '${RESTORE_TEST_DB}'."
    fi
else
    log "NOTICE: Scratch database '${RESTORE_TEST_DB}' not accessible with configured credentials. Skipping live restore check."
fi

# Optional GPG Encryption
FINAL_PATH="${BACKUP_PATH}"
FINAL_FILENAME="${BACKUP_FILENAME}"

if [[ -n "${GPG_RECIPIENT}" ]]; then
    log "Encrypting backup with GPG for recipient: ${GPG_RECIPIENT}..."
    gpg --batch --yes --encrypt --recipient "${GPG_RECIPIENT}" "${BACKUP_PATH}" || fail "GPG encryption failed!"
    rm -f "${BACKUP_PATH}"
    FINAL_PATH="${BACKUP_PATH}.gpg"
    FINAL_FILENAME="${BACKUP_FILENAME}.gpg"
    FINAL_SIZE="$(stat -c%s "${FINAL_PATH}" 2>/dev/null || stat -f%z "${FINAL_PATH}")"
    FINAL_SHA256="$(sha256sum "${FINAL_PATH}" | awk '{print $1}')"
else
    FINAL_SIZE="${BACKUP_SIZE}"
    FINAL_SHA256="${BACKUP_SHA256}"
fi

# Optional Off-site Sync via Rclone
OFFSITE_SYNCED="false"
if [[ -n "${RCLONE_REMOTE}" ]]; then
    if command -v rclone >/dev/null 2>&1; then
        log "Syncing backup to offsite remote: ${RCLONE_REMOTE}..."
        if rclone copy "${FINAL_PATH}" "${RCLONE_REMOTE}"; then
            OFFSITE_SYNCED="true"
            log "Offsite backup sync successful."
        else
            log "WARNING: Rclone sync to ${RCLONE_REMOTE} failed!"
        fi
    else
        log "WARNING: rclone command not found. Offsite sync skipped."
    fi
fi

ENDED_AT="$(date -u +'%s')"
DURATION="$((ENDED_AT - STARTED_AT))"

# Write JSON status file for monitoring and admin health check
cat <<EOF > "${STATUS_FILE}"
{
  "timestamp": "$(date -u +'%Y-%m-%dT%H:%M:%SZ')",
  "filename": "${FINAL_FILENAME}",
  "size_bytes": ${FINAL_SIZE},
  "sha256": "${FINAL_SHA256}",
  "restore_verified": ${RESTORE_VERIFIED},
  "verified_at": "$(date -u +'%Y-%m-%dT%H:%M:%SZ')",
  "tables_count": ${TABLE_COUNT},
  "offsite_synced": ${OFFSITE_SYNCED},
  "duration_seconds": ${DURATION}
}
EOF
chmod 644 "${STATUS_FILE}"

# Prune old local backups
log "Pruning backups older than ${RETENTION_DAYS} days in ${BACKUP_DIR}..."
find "${BACKUP_DIR}" -name "shop-db-*.sql.gz*" -type f -mtime "+${RETENTION_DAYS}" -exec rm -f {} + || true

log "Backup completed in ${DURATION}s. Status written to ${STATUS_FILE}."
