#!/usr/bin/env bash
# =============================================================================
# Ztrack Energy — Encrypted MySQL backup, offsite R2 upload, verification & restore
# Install:  sudo install -m 750 -o root -g root deploy/ztrack-backup.sh /usr/local/bin/ztrack-backup.sh
#
#   ztrack-backup.sh backup             # daily full dump -> AES-256 -> R2 backups/mysql/ (default)
#   ztrack-backup.sh binlogs            # hourly: ship closed binlogs -> R2 backups/binlog/ (PITR)
#   ztrack-backup.sh verify             # download latest, checksum, decrypt, test-restore to scratch DB
#   ztrack-backup.sh restore latest|KEY --yes   # restore into DB_DATABASE (DESTRUCTIVE)
#
# Cron (/etc/cron.d/ztrack-backup):
#   15 2 * * *  root /usr/local/bin/ztrack-backup.sh backup  >> /var/log/ztrack-backup.log 2>&1
#   5  * * * *  root /usr/local/bin/ztrack-backup.sh binlogs >> /var/log/ztrack-backup.log 2>&1
#   45 3 * * 0  root /usr/local/bin/ztrack-backup.sh verify  >> /var/log/ztrack-backup.log 2>&1
#
# Requirements: mysql-client, gzip, openssl, awscli v2 (R2 is S3-compatible).
# Secrets: DB_* and R2_* are read from the Laravel .env; the encryption passphrase lives in
#          /etc/ztrack/backup.key (chmod 600) and MUST also be stored offline (password manager).
# =============================================================================
set -Eeuo pipefail
umask 077

ENV_FILE="${ENV_FILE:-/var/www/ztrack-solar/shared/.env}"
PASSPHRASE_FILE="${BACKUP_PASSPHRASE_FILE:-/etc/ztrack/backup.key}"
BACKUP_DIR="${BACKUP_DIR:-/var/backups/ztrack-mysql}"
BINLOG_DIR="${BINLOG_DIR:-/var/lib/mysql}"
STATE_DIR="${STATE_DIR:-/var/lib/ztrack-backup}"
RETENTION_DAYS="${RETENTION_DAYS:-14}"
R2_PREFIX_DUMPS="backups/mysql"
R2_PREFIX_BINLOGS="backups/binlog"

log()  { echo "[$(date -u +%FT%TZ)] $*"; }
fail() { log "ERROR: $*"; alert "Ztrack backup FAILED on $(hostname): $*"; exit 1; }
trap 'fail "line ${LINENO}: ${BASH_COMMAND}"' ERR

# --- Load DB_* / R2_* / ALERT_* keys from the Laravel .env (no eval of arbitrary lines) ---
if [[ -f "$ENV_FILE" ]]; then
    while IFS='=' read -r key value; do
        [[ "$key" =~ ^(DB_HOST|DB_PORT|DB_DATABASE|DB_USERNAME|DB_PASSWORD|R2_ACCESS_KEY_ID|R2_SECRET_ACCESS_KEY|R2_BUCKET|R2_ENDPOINT|ALERT_SLACK_WEBHOOK_URL|ALERT_TELEGRAM_BOT_TOKEN|ALERT_TELEGRAM_CHAT_ID)$ ]] || continue
        value="${value%\"}"; value="${value#\"}"; value="${value%\'}"; value="${value#\'}"
        if [[ -z "${!key:-}" ]]; then export "$key=$value"; fi
    done < <(grep -E '^[A-Z_]+=' "$ENV_FILE")
fi

DB_HOST="${DB_HOST:-127.0.0.1}"; DB_PORT="${DB_PORT:-3306}"; DB_DATABASE="${DB_DATABASE:-ztrack_solar}"
export AWS_ACCESS_KEY_ID="${R2_ACCESS_KEY_ID:-}" AWS_SECRET_ACCESS_KEY="${R2_SECRET_ACCESS_KEY:-}" AWS_DEFAULT_REGION="auto"

alert() {
    local msg="$1"
    if [[ -n "${ALERT_SLACK_WEBHOOK_URL:-}" ]]; then
        curl -fsS -m 5 -H 'Content-Type: application/json' -d "{\"text\":\"${msg//\"/\\\"}\"}" "$ALERT_SLACK_WEBHOOK_URL" >/dev/null || true
    fi
    if [[ -n "${ALERT_TELEGRAM_BOT_TOKEN:-}" && -n "${ALERT_TELEGRAM_CHAT_ID:-}" ]]; then
        curl -fsS -m 5 "https://api.telegram.org/bot${ALERT_TELEGRAM_BOT_TOKEN}/sendMessage" \
            --data-urlencode "chat_id=${ALERT_TELEGRAM_CHAT_ID}" --data-urlencode "text=${msg}" >/dev/null || true
    fi
}

# MySQL credentials via a temp defaults file (never on the command line / in `ps`)
MYCNF="$(mktemp)"
cleanup() { rm -f "$MYCNF"; [[ -n "${WORK_DIR:-}" ]] && rm -rf "$WORK_DIR"; }
trap cleanup EXIT
printf '[client]\nhost=%s\nport=%s\nuser=%s\npassword=%s\n' "$DB_HOST" "$DB_PORT" "${DB_USERNAME:-ztrack}" "${DB_PASSWORD:-}" > "$MYCNF"

require() { for bin in "$@"; do command -v "$bin" >/dev/null 2>&1 || fail "missing dependency: $bin"; done; }
r2()      { aws --endpoint-url "$R2_ENDPOINT" "$@"; }
encrypt() { openssl enc -aes-256-cbc -pbkdf2 -iter 200000 -salt -pass "file:${PASSPHRASE_FILE}"; }
decrypt() { openssl enc -d -aes-256-cbc -pbkdf2 -iter 200000 -pass "file:${PASSPHRASE_FILE}"; }

preflight() {
    require mysqldump mysql gzip openssl sha256sum aws curl
    [[ -s "$PASSPHRASE_FILE" ]] || fail "encryption passphrase file missing: $PASSPHRASE_FILE"
    [[ -n "${R2_BUCKET:-}" && -n "${R2_ENDPOINT:-}" && -n "$AWS_ACCESS_KEY_ID" ]] || fail "R2_BUCKET / R2_ENDPOINT / R2 keys not configured"
    mkdir -p "$BACKUP_DIR" "$STATE_DIR"
}

upload_verified() { # $1 local file, $2 remote key
    local local_file="$1" key="$2" local_size remote_size
    r2 s3 cp "$local_file" "s3://${R2_BUCKET}/${key}" --only-show-errors
    local_size="$(stat -c %s "$local_file")"
    remote_size="$(r2 s3api head-object --bucket "$R2_BUCKET" --key "$key" --query ContentLength --output text)"
    [[ "$local_size" == "$remote_size" ]] || fail "R2 size mismatch for ${key} (local ${local_size} != remote ${remote_size})"
}

cmd_backup() {
    preflight
    local ts file
    ts="$(date -u +%Y%m%d_%H%M%S)"
    file="${BACKUP_DIR}/ztrack_solar_${ts}.sql.gz.enc"

    log "Dumping ${DB_DATABASE} (consistent InnoDB snapshot, no table locks)"
    mysqldump --defaults-extra-file="$MYCNF" --single-transaction --quick --routines --triggers --events \
        --hex-blob --set-gtid-purged=OFF ${DUMP_EXTRA_OPTS:---source-data=2} --no-tablespaces "$DB_DATABASE" \
        | gzip -6 | encrypt > "$file"

    sha256sum "$file" | awk '{print $1}' > "${file}.sha256"
    upload_verified "$file" "${R2_PREFIX_DUMPS}/$(basename "$file")"
    upload_verified "${file}.sha256" "${R2_PREFIX_DUMPS}/$(basename "$file").sha256"

    log "Pruning local + R2 dumps older than ${RETENTION_DAYS} days"
    find "$BACKUP_DIR" -type f -name 'ztrack_solar_*.sql.gz.enc*' -mtime +"$RETENTION_DAYS" -delete
    local cutoff
    cutoff="$(date -u -d "-${RETENTION_DAYS} days" +%Y%m%d)"
    r2 s3 ls "s3://${R2_BUCKET}/${R2_PREFIX_DUMPS}/" | awk '{print $4}' | while read -r obj; do
        local d
        d="$(sed -n 's/^ztrack_solar_\([0-9]\{8\}\)_.*/\1/p' <<<"$obj")"
        if [[ -n "$d" && "$d" -lt "$cutoff" ]]; then
            r2 s3 rm "s3://${R2_BUCKET}/${R2_PREFIX_DUMPS}/${obj}" --only-show-errors
        fi
    done

    log "Backup OK: s3://${R2_BUCKET}/${R2_PREFIX_DUMPS}/$(basename "$file") ($(du -h "$file" | cut -f1))"
}

cmd_binlogs() {
    preflight
    mysql --defaults-extra-file="$MYCNF" -e 'FLUSH BINARY LOGS'
    local active
    active="$(mysql --defaults-extra-file="$MYCNF" -N -e 'SHOW MASTER STATUS' | awk '{print $1}')"
    shopt -s nullglob
    for path in "${BINLOG_DIR}"/binlog.[0-9]*; do
        local name
        name="$(basename "$path")"
        [[ "$name" == "$active" || -f "${STATE_DIR}/${name}.shipped" ]] && continue
        encrypt < "$path" > "${BACKUP_DIR}/${name}.enc"
        upload_verified "${BACKUP_DIR}/${name}.enc" "${R2_PREFIX_BINLOGS}/${name}.enc"
        rm -f "${BACKUP_DIR}/${name}.enc"
        touch "${STATE_DIR}/${name}.shipped"
        log "Shipped binlog ${name}"
    done
}

fetch_dump() { # $1 = latest | object key ; uses $WORK_DIR (created by caller), prints decrypted .sql.gz path
    local key="$1"
    if [[ "$key" == "latest" ]]; then
        key="${R2_PREFIX_DUMPS}/$(r2 s3 ls "s3://${R2_BUCKET}/${R2_PREFIX_DUMPS}/" | awk '{print $4}' | grep -E '\.sql\.gz\.enc$' | sort | tail -n 1)"
    fi
    r2 s3 cp "s3://${R2_BUCKET}/${key}" "${WORK_DIR}/dump.enc" --only-show-errors
    r2 s3 cp "s3://${R2_BUCKET}/${key}.sha256" "${WORK_DIR}/dump.sha256" --only-show-errors
    [[ "$(sha256sum "${WORK_DIR}/dump.enc" | awk '{print $1}')" == "$(cat "${WORK_DIR}/dump.sha256")" ]] \
        || fail "checksum mismatch for ${key}"
    decrypt < "${WORK_DIR}/dump.enc" > "${WORK_DIR}/dump.sql.gz"
    gzip -t "${WORK_DIR}/dump.sql.gz"
    log "Fetched & verified ${key}" >&2
    echo "${WORK_DIR}/dump.sql.gz"
}

cmd_verify() {
    preflight
    local dump scratch="ztrack_restore_verify" users tables
    WORK_DIR="$(mktemp -d)"
    dump="$(fetch_dump latest)"
    mysql --defaults-extra-file="$MYCNF" -e "DROP DATABASE IF EXISTS \`${scratch}\`; CREATE DATABASE \`${scratch}\`"
    gunzip -c "$dump" | mysql --defaults-extra-file="$MYCNF" "$scratch"
    tables="$(mysql --defaults-extra-file="$MYCNF" -N -e "SELECT COUNT(*) FROM information_schema.tables WHERE table_schema='${scratch}'")"
    users="$(mysql --defaults-extra-file="$MYCNF" -N -e "SELECT COUNT(*) FROM \`${scratch}\`.users")"
    mysql --defaults-extra-file="$MYCNF" -e "DROP DATABASE \`${scratch}\`"
    [[ "$tables" -gt 10 && "$users" -gt 0 ]] || fail "restore verification failed (tables=${tables}, users=${users})"
    log "Restore verification OK (tables=${tables}, users=${users})"
}

cmd_restore() {
    preflight
    [[ "${2:-}" == "--yes" ]] || fail "restore is destructive: re-run with '--yes' (e.g. ztrack-backup.sh restore latest --yes)"
    local dump
    WORK_DIR="$(mktemp -d)"
    dump="$(fetch_dump "${1:-latest}")"
    log "Restoring into ${DB_DATABASE} (put the app in maintenance mode first: php artisan down)"
    mysql --defaults-extra-file="$MYCNF" -e "CREATE DATABASE IF NOT EXISTS \`${DB_DATABASE}\` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci"
    gunzip -c "$dump" | mysql --defaults-extra-file="$MYCNF" "$DB_DATABASE"
    log "Restore complete. Binlog coordinates for PITR replay:"
    gunzip -c "$dump" | head -n 40 | grep -m1 -E 'CHANGE (MASTER|REPLICATION SOURCE) TO' || log "(no binlog coordinates in dump)"
}

case "${1:-backup}" in
    backup)  cmd_backup ;;
    binlogs) cmd_binlogs ;;
    verify)  cmd_verify ;;
    restore) shift; cmd_restore "$@" ;;
    *) echo "Usage: $0 {backup|binlogs|verify|restore latest|KEY --yes}"; exit 2 ;;
esac
