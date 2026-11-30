#!/usr/bin/env bash
# ==============================================================================
# Shop — Production Database Restore Script
# Restores a verified backup file into the target database
# ==============================================================================
set -euo pipefail

LOG_DIR="/var/log/shop"
LOG_FILE="${LOG_DIR}/restore.log"
mkdir -p "${LOG_DIR}"

log() {
    local msg="[$(date -u +'%Y-%m-%dT%H:%M:%SZ')] [RESTORE] $*"
    echo "${msg}"
    echo "${msg}" >> "${LOG_FILE}"
}

fail() {
    local msg="[$(date -u +'%Y-%m-%dT%H:%M:%SZ')] [RESTORE ERROR] $*"
    echo "${msg}" >&2
    echo "${msg}" >> "${LOG_FILE}"
    exit 1
}

# Require explicit safety confirmation
if [[ $# -lt 2 ]] || [[ "$2" != "--confirm=RESTORE_SHOP_DATABASE" ]]; then
    fail "SAFETY ABORT: You must provide the backup file and confirmation flag.\nUsage: $0 <path-to-backup.sql.gz[.gpg]> --confirm=RESTORE_SHOP_DATABASE"
fi

BACKUP_FILE="$1"
if [[ ! -f "${BACKUP_FILE}" ]]; then
    fail "Backup file not found: ${BACKUP_FILE}"
fi

# Load database settings if available
if [[ -f "/etc/shop/backup.env" ]]; then
    # shellcheck disable=SC1091
    source "/etc/shop/backup.env"
fi

DB_HOST="${DB_HOST:-127.0.0.1}"
DB_PORT="${DB_PORT:-3306}"
DB_NAME="${DB_NAME:-shop}"
DB_USER="${RESTORE_DB_USER:-root}"
DB_PASS="${RESTORE_DB_PASS:-}"

log "Preparing to restore ${BACKUP_FILE} into database '${DB_NAME}' on ${DB_HOST}:${DB_PORT}..."

TMP_DIR="$(mktemp -d /tmp/shop-restore.XXXXXX)"
trap 'rm -rf "${TMP_DIR}"' EXIT

WORK_FILE="${BACKUP_FILE}"

# Decrypt GPG if encrypted
if [[ "${BACKUP_FILE}" == *.gpg ]]; then
    log "Decrypting GPG backup file..."
    WORK_FILE="${TMP_DIR}/decrypted.sql.gz"
    gpg --batch --yes --decrypt --output "${WORK_FILE}" "${BACKUP_FILE}" || fail "GPG decryption failed!"
fi

# Validate gzip integrity
log "Checking gzip archive integrity..."
gzip -t "${WORK_FILE}" || fail "Gzip integrity check failed! Archive may be corrupted."

# Import into MySQL
log "Importing database dump into '${DB_NAME}'..."
MYSQL_CMD=(
    mysql
    "--host=${DB_HOST}"
    "--port=${DB_PORT}"
    "--user=${DB_USER}"
)
if [[ -n "${DB_PASS}" ]]; then
    MYSQL_CMD+=("--password=${DB_PASS}")
fi

"${MYSQL_CMD[@]}" -e "CREATE DATABASE IF NOT EXISTS \`${DB_NAME}\` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;" || fail "Failed to connect to MySQL or create database."

zcat "${WORK_FILE}" | "${MYSQL_CMD[@]}" "${DB_NAME}" || fail "Database import failed!"

# Sanity check table count
TABLE_COUNT="$("${MYSQL_CMD[@]}" -N -e "SELECT count(*) FROM information_schema.tables WHERE table_schema='${DB_NAME}';")"
log "Restore completed successfully! Active tables in '${DB_NAME}': ${TABLE_COUNT}"

# Re-optimize Laravel application caches if installed
APP_DIR="/var/www/shop/current"
if [[ -d "${APP_DIR}" ]] && [[ -f "${APP_DIR}/artisan" ]]; then
    log "Clearing application cache and warming caches..."
    sudo -u www-data php "${APP_DIR}/artisan" cache:clear || true
    sudo -u www-data php "${APP_DIR}/artisan" config:cache || true
fi

log "Database restore finished successfully."
