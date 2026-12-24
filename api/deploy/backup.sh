#!/usr/bin/env bash
# Nightly backup of both databases, kept 30 days, and of the log archives (logs older than 90 days, which are no longer in
# the database), kept for good. Install: copy to /usr/local/bin/bootbox-backup, set SITE, chmod +x, and in root's crontab:
#            30 2 * * * /usr/local/bin/bootbox-backup
# Credentials come from /root/.my.cnf ([client] user=... password=...), never from this file. Copy the folder off the
# server too (another machine or cloud storage): a backup on the same disk does not survive the disk.
set -euo pipefail
DIR=/var/backups/bootbox
SITE=/www/wwwroot/bootbox   # SITE_DIR of .env.deploy
mkdir -p "$DIR"
STAMP=$(date +%Y-%m-%d_%H%M)
for db in bootbox_main bootbox_logs; do
  mysqldump --single-transaction --routines --triggers "$db" | gzip > "$DIR/${db}_${STAMP}.sql.gz"
done
# Archives never change once written, so each is copied once. With LOG_ARCHIVE_DISK set (s3), back up that storage instead.
ARCHIVES="$SITE/system/storage/app/private/log-archives"
if [[ -d "$ARCHIVES" ]]; then cp -Rn "$ARCHIVES" "$DIR/"; fi
find "$DIR" -name '*.sql.gz' -mtime +30 -delete
