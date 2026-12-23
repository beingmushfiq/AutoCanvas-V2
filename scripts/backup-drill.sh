#!/usr/bin/env bash
# Backup-and-restore drill (docs/runbooks/backup-restore.md).
# Dumps the database, restores the dump into a scratch database, compares row counts for every
# table, then drops the scratch database. Exits non-zero if any table differs.
#
# Uses the mysql and mysqldump clients on PATH. Defaults target the local MySQL with the app user,
# which may create and drop autocanvas* scratch databases. For staging, set MYSQL_HOST, MYSQL_PORT,
# MYSQL_USER, MYSQL_PASSWORD and MYSQL_DATABASE.
set -euo pipefail

HOST="${MYSQL_HOST:-127.0.0.1}"
PORT="${MYSQL_PORT:-3306}"
DB="${MYSQL_DATABASE:-autocanvas}"
USER_NAME="${MYSQL_USER:-autocanvas}"
export MYSQL_PWD="${MYSQL_PASSWORD:-autocanvas_local_only}"
SCRATCH="${DB}_restore_drill"
OUT_DIR="${BACKUP_DIR:-$(dirname "$0")/../.backups}"
STAMP="$(date -u +%Y%m%dT%H%M%SZ)"
DUMP="$OUT_DIR/${DB}-${STAMP}.sql.gz"

mysql_exec() { mysql -h"$HOST" -P"$PORT" -u"$USER_NAME" "$@"; }

mkdir -p "$OUT_DIR"
echo "1/4 Dumping $DB to $DUMP"
mysqldump -h"$HOST" -P"$PORT" -u"$USER_NAME" --single-transaction --routines --triggers --no-tablespaces "$DB" | gzip > "$DUMP"

echo "2/4 Restoring into $SCRATCH"
mysql_exec -e "DROP DATABASE IF EXISTS \`$SCRATCH\`; CREATE DATABASE \`$SCRATCH\`;"
gunzip -c "$DUMP" | mysql_exec "$SCRATCH"

echo "3/4 Comparing row counts"
# Any failed query aborts the drill: a count that silently comes back empty on both sides would
# otherwise "match" and report a false PASS. tr strips the CR that Windows mysql.exe appends.
counts() {
  local tables t n
  tables=$(mysql_exec -N -e "SELECT table_name FROM information_schema.tables WHERE table_schema='$1' AND table_type='BASE TABLE' ORDER BY table_name" | tr -d '\r')
  [ -n "$tables" ] || { echo "No tables found in $1." >&2; return 1; }
  for t in $tables; do
    n=$(mysql_exec -N -e "SELECT COUNT(*) FROM \`$1\`.\`$t\`" | tr -d '\r')
    [[ "$n" =~ ^[0-9]+$ ]] || { echo "Could not count $1.$t." >&2; return 1; }
    echo "$t $n"
  done
}
SOURCE_COUNTS=$(counts "$DB")
RESTORE_COUNTS=$(counts "$SCRATCH")
diff <(echo "$SOURCE_COUNTS") <(echo "$RESTORE_COUNTS") && status=0 || status=1

echo "4/4 Dropping $SCRATCH"
mysql_exec -e "DROP DATABASE \`$SCRATCH\`;"

if [ "$status" -eq 0 ]; then
  echo "PASS: all $(echo "$SOURCE_COUNTS" | wc -l | tr -d ' ') tables match the source ($(du -h "$DUMP" | cut -f1) dump kept at $DUMP)."
else
  echo "FAIL: row counts differ between $DB and its restore." >&2
fi
exit "$status"
