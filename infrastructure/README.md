# Local Infrastructure — Laragon Native Setup

AutoCanvas runs locally **without Docker**. Start these services from **Laragon** (`C:\laragon`):

| Service | Laragon Binary | Port | Purpose |
|---|---|---|---|
| **MySQL 8.0** | `mysql-8.0.40-winx64` | `3306` | Primary database (`autocanvas`), tests (`autocanvas_test`), e2e (`autocanvas_e2e`) |
| **Redis** | `redis-x64-5.0.14.1` | `6379` | Cache & queue worker (`REDIS_CLIENT=predis`) |
| **Mailpit** | `mailpit 1.22.3` | `1025` (SMTP), `8025` (UI) | Local email capture |
| **Signed Local Media** | Built into Laravel (`MEDIA_DISK=local`) | `8000` (via API) | Private media uploads/downloads via `URL::temporarySignedRoute` |

## One-time MySQL setup

```sql
CREATE DATABASE IF NOT EXISTS autocanvas CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
CREATE DATABASE IF NOT EXISTS autocanvas_test CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
CREATE DATABASE IF NOT EXISTS autocanvas_e2e CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;

CREATE USER IF NOT EXISTS 'autocanvas'@'127.0.0.1' IDENTIFIED BY 'autocanvas_local_only';
CREATE USER IF NOT EXISTS 'autocanvas'@'localhost' IDENTIFIED BY 'autocanvas_local_only';
GRANT ALL PRIVILEGES ON autocanvas.* TO 'autocanvas'@'127.0.0.1', 'autocanvas'@'localhost';
GRANT ALL PRIVILEGES ON autocanvas_test.* TO 'autocanvas'@'127.0.0.1', 'autocanvas'@'localhost';
GRANT ALL PRIVILEGES ON autocanvas_e2e.* TO 'autocanvas'@'127.0.0.1', 'autocanvas'@'localhost';
FLUSH PRIVILEGES;
```

## Quick start

```powershell
# From repo root: verifies/starts Laragon services and runs API, queue, scheduler, and Vite
.\scripts\dev-local.ps1
```

Staging and production deployments set `MEDIA_DISK=media` with S3-compatible `AWS_*` credentials.
