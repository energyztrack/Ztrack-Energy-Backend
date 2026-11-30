#!/usr/bin/env bash
set -euo pipefail

BACKUP_DIR="/var/backups/ztrack-mysql"
TIMESTAMP=$(date +"%Y%m%d_%H%M%S")
mkdir -p "$BACKUP_DIR"

mysqldump --single-transaction --routines --triggers \
  -u "${DB_USERNAME:-ztrack}" -p"${DB_PASSWORD}" "${DB_DATABASE:-ztrack_solar}" \
  | gzip > "${BACKUP_DIR}/ztrack_solar_${TIMESTAMP}.sql.gz"

# Retain last 14 days
find "$BACKUP_DIR" -type f -name "*.sql.gz" -mtime +14 -delete
echo "Backup completed: ${BACKUP_DIR}/ztrack_solar_${TIMESTAMP}.sql.gz"
