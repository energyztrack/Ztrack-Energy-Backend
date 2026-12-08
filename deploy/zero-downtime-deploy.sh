#!/usr/bin/env bash
# Zero-downtime atomic release deploy script for Ztrack Energy (Ubuntu KVM)
set -euo pipefail

APP_ROOT="/var/www/ztrack-solar"
RELEASES_DIR="${APP_ROOT}/releases"
SHARED_DIR="${APP_ROOT}/shared"
CURRENT_LINK="${APP_ROOT}/current"
REPO_DIR="${APP_ROOT}/repo"
TIMESTAMP="$(date +%Y%m%d%H%M%S)"
RELEASE_DIR="${RELEASES_DIR}/${TIMESTAMP}"
KEEP_RELEASES=5

echo "==> Starting zero-downtime deploy: ${TIMESTAMP}"

mkdir -p "$RELEASES_DIR" "$SHARED_DIR/storage/app/public" "$SHARED_DIR/storage/framework/cache" \
         "$SHARED_DIR/storage/framework/sessions" "$SHARED_DIR/storage/framework/views" "$SHARED_DIR/storage/logs"

if [ ! -f "${SHARED_DIR}/.env" ]; then
    echo "ERROR: ${SHARED_DIR}/.env not found!" >&2
    exit 1
fi

# 1. Populate new release directory from local git mirror or working copy
mkdir -p "$RELEASE_DIR"
if [ -d "${REPO_DIR}/.git" ]; then
    git -C "$REPO_DIR" fetch --all --prune
    git -C "$REPO_DIR" archive HEAD | tar -x -C "$RELEASE_DIR"
else
    rsync -a --exclude='.git' --exclude='node_modules' --exclude='vendor' --exclude='storage' --exclude='.env' \
        "${APP_ROOT}/source/" "$RELEASE_DIR/"
fi

# 2. Link shared .env & persistent storage
ln -sfn "${SHARED_DIR}/.env" "${RELEASE_DIR}/.env"
rm -rf "${RELEASE_DIR}/storage"
ln -sfn "${SHARED_DIR}/storage" "${RELEASE_DIR}/storage"

# 3. Install dependencies & optimize Laravel caches inside unlinked release dir
cd "$RELEASE_DIR"
composer install --no-dev --optimize-autoloader --no-interaction --prefer-dist

php artisan migrate --force
php artisan config:cache
php artisan route:cache
php artisan view:cache
php artisan event:cache

# 4. Atomic symlink switch (sub-millisecond cutover)
ln -sfn "$RELEASE_DIR" "${CURRENT_LINK}.tmp"
mv -Tf "${CURRENT_LINK}.tmp" "$CURRENT_LINK"

# 5. Gracefully reload PHP 8.3 FPM (OPcache reset) & restart queue workers
sudo systemctl reload php8.3-fpm
php "${CURRENT_LINK}/artisan" queue:restart
if command -v supervisorctl >/dev/null 2>&1; then
    sudo supervisorctl restart ztrack-queue-worker:* ztrack-scheduler || true
fi

# 5b. Post-deploy deep health check (MySQL, Redis, queue, R2) with automatic rollback on 503
HEALTH_URL="${HEALTH_URL:-http://127.0.0.1/api/v1/health}"
PREVIOUS_RELEASE="$(ls -1dt "${RELEASES_DIR}"/*/ 2>/dev/null | sed -n '2p')"
sleep 3
if ! curl -fsS -m 10 -H 'Host: localhost' "$HEALTH_URL" >/dev/null; then
    echo "==> Health check FAILED for ${TIMESTAMP}" >&2
    if [ -n "$PREVIOUS_RELEASE" ]; then
        ln -sfn "${PREVIOUS_RELEASE%/}" "${CURRENT_LINK}.tmp"
        mv -Tf "${CURRENT_LINK}.tmp" "$CURRENT_LINK"
        sudo systemctl reload php8.3-fpm
        php "${CURRENT_LINK}/artisan" queue:restart
        echo "==> Rolled back to ${PREVIOUS_RELEASE}" >&2
    fi
    exit 1
fi

# 6. Prune old releases, retaining last 5
cd "$RELEASES_DIR"
ls -1dt */ 2>/dev/null | tail -n +$((KEEP_RELEASES + 1)) | xargs -r rm -rf

echo "==> Deploy ${TIMESTAMP} active at ${CURRENT_LINK}"
