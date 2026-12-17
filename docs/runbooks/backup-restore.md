# Backup and restore

**Owner:** on-call engineer. **When:** before every release, monthly, and after any change to the database host or backup tooling (RELEASE_CHECKLIST.md, "Backup verified; restore drill current").

## What is backed up

| Data | Where | How it is restored |
|---|---|---|
| Database (all tenants) | MySQL | `mysqldump --single-transaction` dumps, kept per the retention policy (DATA_GOVERNANCE.md §3) |
| Media, website releases, UGC files | S3-compatible object storage | Provider versioning and replication; restore by object key |
| Encryption keys and secrets | Secret manager, never in backups | Restored from the secret manager; without `APP_KEY` and the secret-vault keys, encrypted columns (tokens, form submissions) can't be read |

Google Business Profile content must not outlive its 30-day limit because of a backup: restoring an older dump must be followed by `php artisan gbp:purge-expired` (D-160).

## The drill

Run against a copy, never against production directly:

```bash
scripts/backup-drill.sh          # Linux, macOS, CI
```

```powershell
scripts/backup-drill.ps1         # Windows
```

The drill dumps the database, restores it into `<database>_restore_drill`, compares row counts for every table, and drops the scratch database. It prints PASS or FAIL and exits non-zero on failure. Dumps are written to `.backups/` (ignored by git); delete them once the drill is recorded.

Record each drill in the release notes: date, who ran it, database size, duration and result.

## Restoring for real

1. Stop the scheduler and queue workers so nothing writes during the restore.
2. Put the app in maintenance mode: `php artisan down`.
3. Restore the chosen dump into a new database and point `DB_DATABASE` at it (keep the damaged one for investigation).
4. Run `php artisan migrate --force` to bring the schema forward, then `php artisan gbp:purge-expired`.
5. `php artisan up`, restart workers and the scheduler, and check `/api/v1/health/ready`.
6. Tell affected customers what was restored and from when; record the incident.
