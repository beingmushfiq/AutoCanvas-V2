# Handoff: continuing AutoCanvas on another machine

Last updated: 14 December 2026. Repository: https://github.com/beingmushfiq/AutoCanvas-V2 (branch `main`).

This guide gets a new Windows machine to the exact point development stopped, and says what to do next.

## 1. Where things stand

- **Stages 0–5 are done, committed and pushed.** Latest Stage commit: `a7c234c` (Stage 5: content approvals, scheduling and reliable publishing). Phase 1 works end to end: sign up → workspace → brand → connect Test Network account → draft → approve → schedule → publish → reconcile.
- **Stage 6 (feed and discovery) is in progress.** See section 5 for what's built and what's left.
- The full plan is in [`DEVELOPMENT_PLAN.md`](DEVELOPMENT_PLAN.md); every design decision so far is in [`DECISIONS.md`](DECISIONS.md) (D-001 to D-072).

> **Before leaving the old machine:** Stage 6 work-in-progress exists only on the old machine until it is committed and pushed. Push it to a branch (for example `stage-6-wip`) or finish Stage 6 first, otherwise the new machine starts from Stage 5. Your local database, uploaded media and `.env` are **not** in Git and don't transfer (that's fine: everything is recreated locally).

## 2. Set up the new Windows machine

### Install the tools

| Tool | Version | Install |
|---|---|---|
| Git | any recent | `winget install Git.Git` |
| PHP | 8.5.x (with curl, mbstring, openssl, pdo_mysql, pdo_sqlite, sqlite3, gd, fileinfo, intl, zip) | Laragon, or `winget install PHP.PHP.8.5`; enable the extensions in `php.ini` |
| Composer | 2.x | `winget install Composer.Composer` |
| Node | 24 LTS | `winget install Schniz.fnm`, then `fnm install 24; fnm use 24` (add `fnm env --use-on-cd \| Out-String \| Invoke-Expression` to your PowerShell profile) |
| pnpm | 12 (pinned in `package.json`) | `corepack enable pnpm` |
| Docker Desktop | recent | `winget install Docker.DockerDesktop`; start it and wait for "Engine running" |

Check versions:

```powershell
php -v; composer -V; node -v; pnpm -v; docker info --format '{{.ServerVersion}}'
```

### Get the code and bootstrap

```powershell
git clone https://github.com/beingmushfiq/AutoCanvas-V2.git D:\autocanvas
cd D:\autocanvas
git config user.name "Mushfiqur Rahman Aayan"
git config user.email "beingmushfiq@gmail.com"
powershell -ExecutionPolicy Bypass -File scripts/bootstrap.ps1
```

If Stage 6 was pushed to a branch, check it out before bootstrapping: `git checkout stage-6-wip`.

The bootstrap is safe to re-run. It starts Docker services (MySQL 8.4, Redis 7.4, Mailpit, SeaweedFS), runs `composer install`, creates `apps/api/.env` from `.env.example` with a new `APP_KEY`, migrates the database, creates the media bucket, runs `pnpm install` and generates the API client.

### Create the MySQL test database (one time)

CI runs the API tests on MySQL. To do the same locally:

```powershell
docker exec autocanvas-mysql mysql -uroot -proot_local_only -e "CREATE DATABASE IF NOT EXISTS autocanvas_test; GRANT ALL ON autocanvas_test.* TO 'autocanvas'@'%';"
```

### Run the app

Four terminals:

```powershell
cd D:\autocanvas\apps\api; php artisan serve
```
```powershell
cd D:\autocanvas; pnpm --filter @autocanvas/web dev
```
```powershell
cd D:\autocanvas\apps\api; php artisan queue:work --queue=default,media,publishing,feeds
```
```powershell
cd D:\autocanvas\apps\api; php artisan schedule:work
```

Open http://localhost:5173. Email (verification, invitations) arrives in Mailpit at http://localhost:8025.

Demo data (optional): `cd apps/api; php artisan db:seed`. The fictional demo accounts are in `apps/api/database/seeders/DatabaseSeeder.php`. To try publishing, connect the **AutoCanvas Test Network** in Settings → Connections; it's simulated and posts nowhere real.

### Verify the setup

```powershell
cd D:\autocanvas; pnpm check
```
```powershell
cd D:\autocanvas\apps\api; composer check
```

Both should pass on a clean checkout of `main`.

## 3. Things that are easy to trip over

- **Node version:** the repo pins Node 24. Newer Node versions print an engine warning; use `fnm use 24`.
- **PowerShell 5.1:** no `&&`; use `;` or `if ($?) { … }`. The bootstrap already handles PS 5.1 quirks.
- **Docker not running** makes the bootstrap stop with a clear message; start Docker Desktop and re-run.
- **Generated API client:** after any change to `contracts/openapi.yaml`, run `pnpm openapi:generate` and commit `packages/api-client/src/generated/schema.ts`. CI fails on drift.
- **Line endings:** `.gitattributes` forces LF. Don't change it.
- **Scheduled posts and feeds** only run while `schedule:work` and the queue worker are running.
- **`APP_ENCRYPTION_KEY`** is empty locally; a key is derived from `APP_KEY`. Connected-account tokens from the old machine can't be decrypted on the new one, so reconnect the Test Network there.

## 4. How development works here

- Work stage by stage from `DEVELOPMENT_PLAN.md`. For each stage: contract → backend → API tests (including cross-tenant isolation) → web UI → web tests → all checks → check in the browser → record decisions → mark the stage done → commit.
- Commit messages are Conventional Commits (`feat: Stage N …`) with no AI attribution lines. Commit to `main`; push only when the owner approves.
- Module layout: API code in `apps/api/app/Modules/<Module>/{Domain,Application,Http,Jobs}`; web code in `apps/web/src/features/<feature>`. All user-facing strings go through i18n (`apps/web/src/i18n/locales/en.json`).
- Every workspace-scoped route needs a `permission:<key>` middleware and an entry in `CrossTenantIsolationTest.php`.

## 5. Stage 6 — feed and discovery: progress

Scope: normalized feed items with provenance, ingestion jobs, checkpoints, dedupe, filters, saved items, ranking v1 with transparent features, "Why am I seeing this?", SSRF-safe URL fetcher; the feed becomes the default landing page.

**Built (backend, on the old machine, uncommitted when this was written):**

- Migration `2026_12_14_090000_create_feed_tables` (feed_sources, feed_items, feed_saves, feed_feedback, feed_preferences, feed_saved_views).
- Module `apps/api/app/Modules/Feed`:
  - `Fetching/SafeFetcher` + `IpPolicy` + `HostResolver`: http(s) on ports 80/443 only, every resolved IP must be public, connection pinned to the checked IP, redirects re-checked (max 3), 2 MB and content-type limits.
  - `Application/FeedParser` (RSS 2.0 and Atom, DTDs rejected, plain text only, feed autodiscovery from HTML), `FeedIngestor` (dedupe by normalized URL), `SourceSyncer` (ETag/Last-Modified, backoff, `failing` after 5 errors), `FeedSourceService`, `FeedRanker` (v1: freshness 0.35, brand terms 0.25, followed topics 0.2, source affinity 0.2), `FeedService`.
  - Controllers for the feed, sources and Discover topics; `SyncFeedSource` job on the `feeds` queue; `feeds:sync-due` (every 5 minutes) and `feeds:prune` (daily, 90-day retention).
- Test Network gained a `feed.read` scope, the `feed.read_connected` capability and simulated account posts.
- API tests: `tests/Feature/Feed/*` (SSRF, sources, ranking, feedback, saves, views, Discover) and isolation entries. All API tests passed (382) and PHPStan was clean.

**Left to do:**

1. Contract: replace the draft feed paths/schemas in `contracts/openapi.yaml` with the implemented endpoints (`/feed`, `/feed/{feedItemId}/explanation|save|feedback`, `/feed/preferences`, `/feed/views`, `/feed-sources`, `/discover/topics`), then `pnpm openapi:generate`.
2. Web: Social Hub at `/social-hub` (tabs For You, Connected, Following, Saved; feed cards with provenance, simulated labels, Save, Open original, Hide/Not relevant/More like this, "Why am I seeing this?", Create from this), source manager (add feed URL, status/freshness, pause/remove/refresh), filters and saved views, feed preferences with reset; Discover at `/discover` (topic summary labelled as a sample, search). Mark both modules built in `apps/web/src/app/navigation.ts`.
3. Web tests, i18n strings.
4. Add the `feeds` queue to `scripts/bootstrap.ps1` and README (README already lists it).
5. Decisions D-073 onward: RSS/Atom as the first real public source; items stored per workspace; SSRF policy; ranking v1 weights and no cross-network engagement comparison; saves are team-level, feedback personal and resettable; 90-day retention; sources managed with `brand.manage`.
6. Run every check, try it in the browser, mark Stage 6 done in `DEVELOPMENT_PLAN.md`, commit.

## 6. Continuing with Claude Code

`CLAUDE.md` at the repo root holds the project rules. On the new machine, open Claude Code in `D:\autocanvas` and start with:

> Read `docs/HANDOFF.md`, `docs/DEVELOPMENT_PLAN.md` and the latest entries in `docs/DECISIONS.md`. Check `git log` and `git status` to confirm where Stage 6 stands, then continue Stage 6 from the "Left to do" list. Run all checks and ask before committing or pushing.
