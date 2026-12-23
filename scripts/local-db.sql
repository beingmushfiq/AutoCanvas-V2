-- Local MySQL setup for AutoCanvas development (Laragon on Windows, or a native MySQL 8.4
-- elsewhere). Run once as an administrative user; safe to re-run. The bootstrap scripts apply it.
-- Credentials are local-only and match apps/api/.env.example. Never use them anywhere else.

CREATE DATABASE IF NOT EXISTS autocanvas CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
CREATE DATABASE IF NOT EXISTS autocanvas_test CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
CREATE DATABASE IF NOT EXISTS autocanvas_e2e CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;

-- One app user for TCP (127.0.0.1) and socket (localhost) connections.
CREATE USER IF NOT EXISTS 'autocanvas'@'localhost' IDENTIFIED BY 'autocanvas_local_only';
CREATE USER IF NOT EXISTS 'autocanvas'@'127.0.0.1' IDENTIFIED BY 'autocanvas_local_only';

-- Every autocanvas* schema: dev, test, e2e, and the scratch databases the rollback and
-- backup drills create and drop. So no script needs the root account after this.
GRANT ALL PRIVILEGES ON `autocanvas%`.* TO 'autocanvas'@'localhost';
GRANT ALL PRIVILEGES ON `autocanvas%`.* TO 'autocanvas'@'127.0.0.1';
FLUSH PRIVILEGES;
