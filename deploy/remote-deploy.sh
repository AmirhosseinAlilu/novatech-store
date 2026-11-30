#!/usr/bin/env bash
# ==============================================================================
# Shop — Atomic Production Deployment Script
# Target: Ubuntu 24.04 LTS (/var/www/shop)
# ==============================================================================
set -euo pipefail

APP_DIR="/var/www/shop"
RELEASES_DIR="${APP_DIR}/releases"
SHARED_DIR="${APP_DIR}/shared"
CURRENT_LINK="${APP_DIR}/current"
LOG_DIR="/var/log/shop"
LOG_FILE="${LOG_DIR}/deploy.log"

mkdir -p "${LOG_DIR}" "${RELEASES_DIR}" "${SHARED_DIR}/storage/app/public" "${SHARED_DIR}/storage/framework/cache" "${SHARED_DIR}/storage/framework/sessions" "${SHARED_DIR}/storage/framework/views" "${SHARED_DIR}/storage/logs"

log() {
    local msg="[$(date -u +'%Y-%m-%dT%H:%M:%SZ')] [DEPLOY] $*"
    echo "${msg}"
    echo "${msg}" >> "${LOG_FILE}"
}

fail() {
    local msg="[$(date -u +'%Y-%m-%dT%H:%M:%SZ')] [DEPLOY ERROR] $*"
    echo "${msg}" >&2
    echo "${msg}" >> "${LOG_FILE}"
    exit 1
}

# Require release tarball path argument
if [[ $# -lt 1 ]]; then
    fail "Usage: $0 <path-to-release-tarball.tar.gz> [--skip-health]"
fi

ARCHIVE_PATH="$1"
SKIP_HEALTH="${2:-false}"

if [[ ! -f "${ARCHIVE_PATH}" ]]; then
    fail "Release archive not found: ${ARCHIVE_PATH}"
fi

# Verify SHA256 companion file if present
SHA_FILE="${ARCHIVE_PATH}.sha256"
if [[ -f "${SHA_FILE}" ]]; then
    log "Verifying release checksum against ${SHA_FILE}..."
    ARCHIVE_DIR="$(dirname "${ARCHIVE_PATH}")"
    (cd "${ARCHIVE_DIR}" && sha256sum -c "$(basename "${SHA_FILE}")") || fail "SHA256 checksum verification failed!"
    log "Checksum verified successfully."
else
    log "WARNING: No .sha256 companion file found. Proceeding with caution."
fi

# Generate release target directory
RELEASE_TIMESTAMP="$(date -u +'%Y%m%d%H%M%S')"
TARGET_DIR="${RELEASES_DIR}/${RELEASE_TIMESTAMP}"
mkdir -p "${TARGET_DIR}"

log "Unpacking release to ${TARGET_DIR}..."
tar -xzf "${ARCHIVE_PATH}" -C "${TARGET_DIR}" || fail "Failed to unpack release archive."

# Store previous release path for rollback
PREVIOUS_RELEASE=""
if [[ -L "${CURRENT_LINK}" ]] && [[ -e "${CURRENT_LINK}" ]]; then
    PREVIOUS_RELEASE="$(readlink -f "${CURRENT_LINK}")"
    log "Current release is: ${PREVIOUS_RELEASE}"
fi

# Link shared environment and storage
log "Linking shared resources (.env, storage)..."
if [[ ! -f "${APP_DIR}/.env" ]]; then
    fail "Master environment file ${APP_DIR}/.env does not exist!"
fi

ln -sfn "${APP_DIR}/.env" "${TARGET_DIR}/.env"
rm -rf "${TARGET_DIR}/storage"
ln -sfn "${SHARED_DIR}/storage" "${TARGET_DIR}/storage"

# Create symlink for public storage uploads if not already linked
if [[ ! -L "${TARGET_DIR}/public/storage" ]]; then
    ln -sfn "${SHARED_DIR}/storage/app/public" "${TARGET_DIR}/public/storage"
fi

# Set proper permissions
log "Configuring file ownership and permissions..."
chown -R www-data:www-data "${TARGET_DIR}"
find "${TARGET_DIR}" -type f -exec chmod 644 {} +
find "${TARGET_DIR}" -type d -exec chmod 755 {} +
chmod 755 "${TARGET_DIR}/artisan"
chmod -R 775 "${SHARED_DIR}/storage" "${TARGET_DIR}/bootstrap/cache"

# Run pre-flight environment and migration validations
log "Running strict environment validation..."
sudo -u www-data php "${TARGET_DIR}/artisan" env:check --strict || fail "Production environment check failed!"

log "Running migration lint checks..."
sudo -u www-data php "${TARGET_DIR}/artisan" migrations:lint || fail "Migration linting found destructive operations without expand-contract justification!"

# Execute database migrations
log "Running database migrations..."
sudo -u www-data php "${TARGET_DIR}/artisan" migrate --force || fail "Database migration failed!"

# Optimize Laravel framework caches
log "Warming configuration, route, and view caches..."
sudo -u www-data php "${TARGET_DIR}/artisan" config:cache || fail "Config cache failed!"
sudo -u www-data php "${TARGET_DIR}/artisan" route:cache || fail "Route cache failed!"
sudo -u www-data php "${TARGET_DIR}/artisan" view:cache || fail "View cache failed!"

# Perform atomic symlink swap
log "Performing atomic symlink switch to ${RELEASE_TIMESTAMP}..."
ln -sfn "${TARGET_DIR}" "${APP_DIR}/current_new"
mv -Tf "${APP_DIR}/current_new" "${CURRENT_LINK}"

# Reload PHP-FPM and restart background queue workers
log "Reloading PHP-FPM and queue workers..."
systemctl reload php8.2-fpm || log "WARNING: Failed to reload php8.2-fpm via systemctl."
if systemctl list-unit-files | grep -q "shop-queue@"; then
    systemctl restart "shop-queue@*" || log "WARNING: Failed to restart queue workers via systemctl."
fi
sudo -u www-data php "${CURRENT_LINK}/artisan" queue:restart || true

# Post-deployment health verification gate
if [[ "${SKIP_HEALTH}" != "--skip-health" ]]; then
    log "Verifying health check gate (polling /api/v1/health)..."
    HEALTH_SUCCESS=false
    MAX_RETRIES=10
    RETRY_INTERVAL=2

    for ((i=1; i<=MAX_RETRIES; i++)); do
        HTTP_STATUS="$(curl -k -s -o /dev/null -w "%{http_code}" "http://127.0.0.1/api/v1/health" || true)"
        if [[ "${HTTP_STATUS}" == "200" ]]; then
            HEALTH_SUCCESS=true
            log "Health check passed on attempt ${i} (HTTP 200)."
            break
        fi
        log "Health check attempt ${i}/${MAX_RETRIES} returned HTTP ${HTTP_STATUS}. Retrying in ${RETRY_INTERVAL}s..."
        sleep "${RETRY_INTERVAL}"
    done

    if [[ "${HEALTH_SUCCESS}" != "true" ]]; then
        log "CRITICAL: Health check gate failed after ${MAX_RETRIES} attempts!"
        if [[ -n "${PREVIOUS_RELEASE}" ]] && [[ -d "${PREVIOUS_RELEASE}" ]]; then
            log "Initiating automatic rollback to previous release: ${PREVIOUS_RELEASE}..."
            bash "${APP_DIR}/deploy/rollback.sh" || fail "Automatic rollback failed!"
            fail "Deployment aborted and automatically rolled back due to health gate failure."
        else
            fail "Health check failed and no previous release is available for rollback!"
        fi
    fi
fi

# Prune older releases (keep latest 5)
log "Pruning old releases (retaining 5 most recent)..."
cd "${RELEASES_DIR}"
ls -dt "${RELEASES_DIR}"/* 2>/dev/null | tail -n +6 | while read -r old_release; do
    if [[ -d "${old_release}" ]] && [[ "${old_release}" != "${TARGET_DIR}" ]]; then
        log "Removing old release: ${old_release}"
        rm -rf "${old_release}"
    fi
done

log "Deployment ${RELEASE_TIMESTAMP} completed successfully!"
