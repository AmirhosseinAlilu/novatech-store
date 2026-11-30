#!/usr/bin/env bash
# ==============================================================================
# Shop — Atomic Rollback Script
# Reverts /var/www/shop/current to the preceding release
# ==============================================================================
set -euo pipefail

APP_DIR="/var/www/shop"
RELEASES_DIR="${APP_DIR}/releases"
CURRENT_LINK="${APP_DIR}/current"
LOG_DIR="/var/log/shop"
LOG_FILE="${LOG_DIR}/deploy.log"

mkdir -p "${LOG_DIR}"

log() {
    local msg="[$(date -u +'%Y-%m-%dT%H:%M:%SZ')] [ROLLBACK] $*"
    echo "${msg}"
    echo "${msg}" >> "${LOG_FILE}"
}

fail() {
    local msg="[$(date -u +'%Y-%m-%dT%H:%M:%SZ')] [ROLLBACK ERROR] $*"
    echo "${msg}" >&2
    echo "${msg}" >> "${LOG_FILE}"
    exit 1
}

if [[ ! -L "${CURRENT_LINK}" ]]; then
    fail "No current release symlink found at ${CURRENT_LINK}"
fi

CURRENT_RELEASE="$(readlink -f "${CURRENT_LINK}")"
log "Active release before rollback: ${CURRENT_RELEASE}"

# Find the most recent release that is NOT the active release
PREVIOUS_RELEASE=""
while read -r release_candidate; do
    if [[ -d "${release_candidate}" ]] && [[ "${release_candidate}" != "${CURRENT_RELEASE}" ]]; then
        PREVIOUS_RELEASE="${release_candidate}"
        break
    fi
done < <(ls -dt "${RELEASES_DIR}"/* 2>/dev/null)

if [[ -z "${PREVIOUS_RELEASE}" ]] || [[ ! -d "${PREVIOUS_RELEASE}" ]]; then
    fail "No previous release found in ${RELEASES_DIR} to roll back to!"
fi

log "Rolling back to previous release: ${PREVIOUS_RELEASE}..."

# Atomic symlink swap
ln -sfn "${PREVIOUS_RELEASE}" "${APP_DIR}/current_rollback"
mv -Tf "${APP_DIR}/current_rollback" "${CURRENT_LINK}"

# Reload PHP-FPM and queue workers
log "Reloading PHP-FPM and queue workers..."
systemctl reload php8.2-fpm || log "WARNING: Failed to reload php8.2-fpm."
if systemctl list-unit-files | grep -q "shop-queue@"; then
    systemctl restart "shop-queue@*" || log "WARNING: Failed to restart queue workers."
fi
sudo -u www-data php "${CURRENT_LINK}/artisan" queue:restart || true

# Verify health after rollback
log "Verifying health check gate after rollback..."
HEALTH_SUCCESS=false
for ((i=1; i<=10; i++)); do
    HTTP_STATUS="$(curl -k -s -o /dev/null -w "%{http_code}" "http://127.0.0.1/api/v1/health" || true)"
    if [[ "${HTTP_STATUS}" == "200" ]]; then
        HEALTH_SUCCESS=true
        log "Rollback health check passed on attempt ${i} (HTTP 200)."
        break
    fi
    sleep 2
done

if [[ "${HEALTH_SUCCESS}" != "true" ]]; then
    fail "CRITICAL: Rollback completed but health check gate failed!"
fi

log "Rollback to ${PREVIOUS_RELEASE} completed successfully!"
