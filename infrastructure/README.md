# Local Infrastructure — Laragon Native Setup

AutoCanvas runs locally **without Docker**. Start these services from **Laragon** (`C:\laragon`):

| Service | Laragon Binary | Port | Purpose |
|---|---|---|---|
| **MySQL 8.0+** (8.4 matches CI) | `mysql-8.x-winx64` | `3306` | Primary database (`autocanvas`), tests (`autocanvas_test`), e2e (`autocanvas_e2e`) |
| **Redis** | `redis-x64-5.0.14.1` | `6379` | Cache & queue worker (`REDIS_CLIENT=predis`) |
| **Mailpit** | `mailpit 1.22.3` | `1025` (SMTP), `8025` (UI) | Local email capture |
| **Signed Local Media** | Built into Laravel (`MEDIA_DISK=local`) | `8000` (via API) | Private media uploads/downloads via `URL::temporarySignedRoute` |

## One-time setup

```powershell
# From repo root, with Laragon running: creates the databases and the local-only app user from
# scripts/local-db.sql, installs dependencies, creates apps/api/.env, migrates, prepares media
.\scripts\bootstrap.ps1
```

[`scripts/local-db.sql`](../scripts/local-db.sql) is the single source for the MySQL setup. It
grants the app user every `autocanvas*` schema (dev, test, e2e and the drills' scratch databases),
so the backup and rollback drills run without `root`. To apply it by hand:
`mysql -h127.0.0.1 -uroot -e "source scripts/local-db.sql"`.

## Day to day

```powershell
# From repo root: verifies/starts Laragon services and runs API, queue, scheduler, and Vite
.\scripts\dev-local.ps1
```

Staging and production deployments set `MEDIA_DISK=media` with S3-compatible `AWS_*` credentials.
