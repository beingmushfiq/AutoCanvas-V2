#!/usr/bin/env bash
# Backup-and-restore drill (docs/runbooks/backup-restore.md).
# Dumps the database, restores the dump into a scratch database, compares row counts for every
# table, then drops the scratch database. Exits non-zero if any table differs.
#
# Defaults target the local Docker stack. For staging, set MYSQL_CONTAINER (or run on a host with
# the mysql client and set MYSQL_HOST), MYSQL_USER, MYSQL_PASSWORD and MYSQL_DATABASE.
set -euo pipefail

CONTAINER="${MYSQL_CONTAINER:-autocanvas-mysql}"
DB="${MYSQL_DATABASE:-autocanvas}"
USER_NAME="${MYSQL_USER:-root}"
PASSWORD="${MYSQL_PASSWORD:-root_local_only}"
SCRATCH="${DB}_restore_drill"
OUT_DIR="${BACKUP_DIR:-$(dirname "$0")/../.backups}"
STAMP="$(date -u +%Y%m%dT%H%M%SZ)"
DUMP="$OUT_DIR/${DB}-${STAMP}.sql.gz"

mysql_exec() { docker exec -i -e MYSQL_PWD="$PASSWORD" "$CONTAINER" mysql -u"$USER_NAME" "$@"; }

mkdir -p "$OUT_DIR"
echo "1/4 Dumping $DB to $DUMP"
docker exec -e MYSQL_PWD="$PASSWORD" "$CONTAINER" mysqldump -u"$USER_NAME" --single-transaction --routines --triggers --no-tablespaces "$DB" | gzip > "$DUMP"

echo "2/4 Restoring into $SCRATCH"
mysql_exec -e "DROP DATABASE IF EXISTS \`$SCRATCH\`; CREATE DATABASE \`$SCRATCH\`;"
gunzip -c "$DUMP" | mysql_exec "$SCRATCH"

echo "3/4 Comparing row counts"
counts() {
  mysql_exec -N -e "SELECT table_name FROM information_schema.tables WHERE table_schema='$1' AND table_type='BASE TABLE' ORDER BY table_name" |
    while read -r t; do echo "$t $(mysql_exec -N -e "SELECT COUNT(*) FROM \`$1\`.\`$t\`")"; done
}
diff <(counts "$DB") <(counts "$SCRATCH") && status=0 || status=1

echo "4/4 Dropping $SCRATCH"
mysql_exec -e "DROP DATABASE \`$SCRATCH\`;"

if [ "$status" -eq 0 ]; then
  echo "PASS: the restore matches the source ($(du -h "$DUMP" | cut -f1) dump kept at $DUMP)."
else
  echo "FAIL: row counts differ between $DB and its restore." >&2
fi
exit "$status"
