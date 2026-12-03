#!/usr/bin/env bash
# Daily compressed MySQL backup + Cloudflare R2 offsite upload with 14-day retention
set -euo pipefail

BACKUP_DIR="${BACKUP_DIR:-/var/backups/ztrack-mysql}"
RETENTION_DAYS="${RETENTION_DAYS:-14}"
TIMESTAMP="$(date +"%Y%m%d_%H%M%S")"
FILENAME="ztrack_solar_${TIMESTAMP}.sql.gz"
LOCAL_PATH="${BACKUP_DIR}/${FILENAME}"

mkdir -p "$BACKUP_DIR"

# Dump consistent InnoDB snapshot without locking tables
mysqldump --single-transaction --quick --routines --triggers \
    -h "${DB_HOST:-127.0.0.1}" \
    -P "${DB_PORT:-3306}" \
    -u "${DB_USERNAME:-ztrack}" \
    -p"${DB_PASSWORD}" \
    "${DB_DATABASE:-ztrack_solar}" \
    | gzip -9 > "$LOCAL_PATH"

# Upload compressed backup to Cloudflare R2 (requires awscli configured with R2 credentials)
if [ -n "${R2_BUCKET:-}" ] && [ -n "${R2_ENDPOINT:-}" ] && command -v aws >/dev/null 2>&1; then
    AWS_ACCESS_KEY_ID="${R2_ACCESS_KEY_ID:-}" \
    AWS_SECRET_ACCESS_KEY="${R2_SECRET_ACCESS_KEY:-}" \
    aws s3 cp "$LOCAL_PATH" "s3://${R2_BUCKET}/backups/mysql/${FILENAME}" \
        --endpoint-url "${R2_ENDPOINT}" \
        --only-show-errors

    # Prune remote R2 backups older than 14 days
    CUTOFF_DATE="$(date -d "-${RETENTION_DAYS} days" +"%Y%m%d")"
    aws s3 ls "s3://${R2_BUCKET}/backups/mysql/" --endpoint-url "${R2_ENDPOINT}" \
        | awk '{print $4}' \
        | while read -r REMOTE_FILE; do
            FILE_DATE="$(echo "$REMOTE_FILE" | sed -n 's/^ztrack_solar_\([0-9]\{8\}\)_.*/\1/p')"
            if [ -n "$FILE_DATE" ] && [ "$FILE_DATE" -lt "$CUTOFF_DATE" ]; then
                aws s3 rm "s3://${R2_BUCKET}/backups/mysql/${REMOTE_FILE}" --endpoint-url "${R2_ENDPOINT}" --only-show-errors
            fi
        done
fi

# Retain last 14 days locally
find "$BACKUP_DIR" -type f -name "*.sql.gz" -mtime +"${RETENTION_DAYS}" -delete

echo "Backup completed: ${LOCAL_PATH}"
