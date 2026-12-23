# Handoff: continuing AutoCanvas on another machine

Last updated: 17 December 2026. Repository: https://github.com/beingmushfiq/AutoCanvas-V2 (branch `main`).

This guide gets a new Windows machine to the exact point development stopped, and says what to do next.

## 1. Where things stand

- **Stages 0–11 are done** (Stage 11 as sub-stages 11a–11e). Phase 1 works end to end: sign up → workspace → brand → connect Test Network account → draft → approve → schedule → publish → reconcile. Stage 6 added the Social Hub feed (the default landing page) and Discover; Stage 7 added AI Studio with credits and bring-your-own keys; Stage 8 added comments, the Inbox, Analytics and notification preferences; Stage 9 added the Automation Center; Stage 10 added plans, billing, agencies and white-label; Stage 11a added UGC Studio; Stage 11b added WhatsApp; Stage 11c added Website Studio; Stage 11d added local presence and reviews (fixture-only); Stage 11e added the Growth hub; see section 5.
- **Roadmap phases 0–7 are done.** Next: **Stage 12, release hardening**, then Stages 13–16 as planned in [`DEVELOPMENT_PLAN.md`](DEVELOPMENT_PLAN.md) §1b (D-170).
- Every design decision so far is in [`DECISIONS.md`](DECISIONS.md) (D-001 to D-170).

> Your local database, uploaded media and `.env` are **not** in Git and don't transfer (that's fine: everything is recreated locally). Make sure your latest work is pushed before switching machines.

## 2. Set up the new Windows machine

### Install the tools

| Tool | Version | Install |
|---|---|---|
| Git | any recent | `winget install Git.Git` |
| PHP | 8.5.x (with curl, mbstring, openssl, pdo_mysql, pdo_sqlite, sqlite3, gd, fileinfo, intl, zip) | Laragon, or `winget install PHP.PHP.8.5`; enable the extensions in `php.ini` |
| Composer | 2.x | `winget install Composer.Composer` |
| Node | 24 LTS | `winget install Schniz.fnm`, then `fnm install 24; fnm use 24` (add `fnm env --use-on-cd \| Out-String \| Invoke-Expression` to your PowerShell profile) |
| pnpm | 12 (pinned in `package.json`) | `corepack enable pnpm` |
| Laragon | 6+ with MySQL 8.4, Redis, Mailpit | `winget install LeNgocKhoa.Laragon`; enable Redis and Mailpit in its menu, then **Start All**. No Docker needed. |

Check versions:

```powershell
php -v; composer -V; node -v; pnpm -v; mysql --version
```

### Get the code and bootstrap

```powershell
git clone https://github.com/beingmushfiq/AutoCanvas-V2.git D:\autocanvas
cd D:\autocanvas
git config user.name "Mushfiqur Rahman Aayan"
git config user.email "beingmushfiq@gmail.com"
powershell -ExecutionPolicy Bypass -File scripts/bootstrap.ps1
```

The bootstrap is safe to re-run. It checks that Laragon's MySQL, Redis and Mailpit are listening, creates the `autocanvas`, `autocanvas_test` and `autocanvas_e2e` databases and the local-only app user (`scripts/local-db.sql`, as MySQL `root`; set `$env:MYSQL_ROOT_PASSWORD` if yours has one), runs `composer install`, creates `apps/api/.env` from `.env.example` with a new `APP_KEY`, migrates, syncs permissions, runs `pnpm install` and generates the API client. Media uses the signed local disk (`MEDIA_DISK=local`, files in `apps/api/storage/app/private`), uploaded and downloaded through signed, expiring URLs under `/api/v1/media/signed/*` (D-228). For day-to-day work `scripts/dev-local.ps1` starts the Laragon services and the app.

### MySQL test database

CI runs the API tests on MySQL. The bootstrap already created `autocanvas_test`; run the suite with:

```powershell
cd apps/api; $env:DB_CONNECTION='mysql'; $env:DB_DATABASE='autocanvas_test'; php artisan test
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
cd D:\autocanvas\apps\api; php artisan queue:work --queue=default,media,publishing,feeds,ai,sync,automation,whatsapp,website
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
- **Laragon not started** makes the bootstrap stop with a clear message (MySQL or Redis not listening); click **Start All** in Laragon and re-run.
- **Generated API client:** after any change to `contracts/openapi.yaml`, run `pnpm openapi:generate` and commit `packages/api-client/src/generated/schema.ts`. CI fails on drift.
- **Line endings:** `.gitattributes` forces LF. Don't change it.
- **Scheduled posts and feeds** only run while `schedule:work` and the queue worker are running.
- **`APP_ENCRYPTION_KEY`** is empty locally; a key is derived from `APP_KEY`. Connected-account tokens from the old machine can't be decrypted on the new one, so reconnect the Test Network there.

## 4. How development works here

- Work stage by stage from `DEVELOPMENT_PLAN.md`. For each stage: contract → backend → API tests (including cross-tenant isolation) → web UI → web tests → all checks → check in the browser → record decisions → mark the stage done → commit.
- Commit messages are Conventional Commits (`feat: Stage N …`) with no AI attribution lines. Commit to `main`; push only when the owner approves.
- Module layout: API code in `apps/api/app/Modules/<Module>/{Domain,Application,Http,Jobs}`; web code in `apps/web/src/features/<feature>`. All user-facing strings go through i18n (`apps/web/src/i18n/locales/en.json`).
- Every workspace-scoped route needs a `permission:<key>` middleware and an entry in `CrossTenantIsolationTest.php`.

## 5. Stage 6 — feed and discovery (done)

- **Social Hub** (`/social-hub`, the default landing page): tabs For You (ranked), Connected, Following, Saved; search and filters; feed cards with source, "Simulated" labels, metrics with their source, Open original, Save (team), Create from this (opens the composer with attribution), Hide / Not relevant / More like this (personal), and "Why am I seeing this?".
- **Sources** dialog: follow an RSS/Atom feed by URL (or a site that links to one), see freshness and plain-language errors, check now, pause, stop following. Connected accounts become sources automatically when the network grants `feed.read_connected`; accounts connected before Stage 6 must be reconnected in Settings → Connections to get the new `feed.read` permission.
- **Personalize** dialog: followed topics and "Reset personalization".
- **Discover** (`/discover`): topics seen in collected posts, labelled as a sample.
- API module `apps/api/app/Modules/Feed`: `SafeFetcher` (SSRF-safe; uses Guzzle's cURL handler so the connection is pinned to the checked IP; don't add the `stream` option, which switches handlers), `FeedParser`, `FeedIngestor`, `SourceSyncer`, `FeedRanker` (v1), `FeedService`; job `SyncFeedSource` on the `feeds` queue; commands `feeds:sync-due` (every 5 minutes) and `feeds:prune` (daily).
- Decisions D-073 to D-080. Public discovery providers (broad search across networks) are not connected; that needs a licensed or approved provider.
## 5b. Stage 7 — AI studio (done)

- **AI Studio** (`/ai-studio`): brief, saved posts as sources, provider and payment choice; results show grounding (brand profile version, sources), billing and checks; "Use in new post" opens the composer.
- **Settings → AI**: credit balance and ledger; the workspace's own provider keys.
- Real AI needs keys in `apps/api/.env`: `ANTHROPIC_API_KEY` for credits on Claude, or `AI_OPENAI_MODEL` / `AI_GEMINI_MODEL` plus prices and keys for the others (see `.env.example`). Without keys, use the **Simulated AI** provider, or add your own key in Settings → AI.
- API modules `Ai` (providers, prompts, generation job on the `ai` queue) and `Billing` (append-only credit ledger). Decisions D-081 to D-092.

## 5c. Stage 8 — collaboration, inbox, analytics (done)

- **Comments** on each post (with @mentions) and **Ask a reviewer** when sending for review.
- **Settings → Notifications**: in-app and email per notification type. Emails go to Mailpit locally.
- **Inbox** (`/inbox`): comments on connected accounts' posts (simulated by the Test Network), assignment, status, reply drafts, AI suggestions, guarded sending.
- **Analytics** (`/analytics`): per-account metrics with source and freshness, post performance, CSV export.
- Modules `Collaboration`, `Inbox`, `Analytics`; pulls run on the `sync` queue. Test Network accounts connected before Stage 8 already have the needed scopes. Decisions D-093 to D-104.

## 5d. Stage 9 — automation and autonomy (done)

- **Automation Center** (`/automation`): workflows from recipes or the editor, activation in Assistant, Copilot or Autopilot, dry runs, run history with every policy check, approvals, the emergency stop and per-account pauses.
- Runs need the worker listening on the `automation` queue and `schedule:work` (for `automation:tick`, scheduled runs and resuming waits).
- Autopilot needs an owner or admin, and still asks unless an action is allowlisted. Approvals notify whoever activated the workflow.
- Module `Automation`. Decisions D-105 to D-116.

## 5e. Stage 10 — plans, billing, agencies (done)

- **Billing** (`/billing`): plan, every limit with its use, AI credits (allowance first, purchased credits never expire), plans with **placeholder prices**, invoices.
- Locally the **simulated payment gateway** is on (`BILLING_GATEWAY=simulated`): checkout opens an in-app test page, nothing is charged, and Billing → Overview has test controls for paid and failed renewals. Its outcomes still arrive as signed webhooks.
- For Stripe (test mode), set `BILLING_GATEWAY=stripe`, `STRIPE_SECRET`, `STRIPE_WEBHOOK_SECRET` and the `STRIPE_PRICE_*` ids in `apps/api/.env`, and point a Stripe webhook (or `stripe listen --forward-to`) at `/api/v1/billing/webhooks/stripe`.
- **Clients** (`/clients`, Agency plan): client workspaces with limits you set, and white-label branding with DNS-verified custom domains.
- `billing:tick` runs hourly under `schedule:work`. Modules `Billing`, `Agency`. Decisions D-117 to D-127.

## 5f. Stage 11a — UGC (done)

- **UGC Studio** (`/ugc-studio`, feature flag `FEATURE_UGC`): creator directory, campaign briefs (with an AI draft of the creator brief), invitations, licences and releases, payment milestones, and a review studio with versions and time-stamped comments.
- Creators are invited into the workspace with the **Creator** role. They see only UGC Studio: their campaigns, the brief, licence terms to accept, and their own submissions.
- Approved images can go into the content library; posts using them are blocked unless the licence covers the network and date and the disclosure is in the text.
- `ugc:rights-check` runs daily under `schedule:work`. Module `Ugc`. Decisions D-128 to D-137.

## 5g. Stage 11b — WhatsApp (done)

- **WhatsApp** (`/whatsapp`, feature flag `FEATURE_WHATSAPP`): inbox with assignment and takeover, contacts with consent evidence, templates with review, keyword flows, campaigns with an audience preview, and Setup.
- Locally use **Setup → Connect a number → Simulated**, then **Simulate a customer message** (try "STOP" or a flow keyword). Nothing reaches real phones.
- For Meta: set `WHATSAPP_PROVIDER=meta`, `WHATSAPP_APP_SECRET` and `WHATSAPP_VERIFY_TOKEN`, point the app's webhook at `/api/v1/whatsapp/webhooks/meta`, and connect with the account id, phone number id and a system-user token.
- Sends run on the `whatsapp` queue. Module `WhatsApp`. Decisions D-138 to D-147.

## 5h. Stage 11c — Website Studio (done)

- **Websites** (`/websites`, feature flag `FEATURE_WEBSITE`): sites with a brief and AI planner, pages built from blocks with revisions, review and a sandboxed preview, design tokens, SEO inspector and redirects, forms with a submissions inbox, and publishing with releases, rollback, domains and health.
- Locally: **Publish → Hosting → Simulated**, approve the home page, then **Publish a new release**. The site is served at `http://localhost:8000/api/v1/hosted/<slug>`.
- For Netlify: connect with a personal access token on the project's Publish tab. Domains need a TXT record `_autocanvas.<domain>` with the code shown, then a CNAME to the Netlify site.
- Releases deploy on the `website` queue; `websites:check-health` runs every 15 minutes. Module `Website`. Decisions D-148 to D-157.

## 5i. Stage 11d — Local presence and reviews (done, fixture-only)

- **Local Presence** (`/local-presence`) and **Reviews** (`/reviews`), feature flag `FEATURE_GBP`. Google access is behind `GBP_POLICY_GATE` (unresolved): only the sample fixture account can be connected and nothing calls Google.
- Try it: Local Presence → confirm authorization → **Connect the sample account**, tick **Managed** on the verified locations, then answer reviews in Reviews (Add a sample review adds more).
- Provider content is deleted after 30 days (`gbp:purge-expired`, hourly) and immediately on disconnect. Module `LocalPresence`. Decisions D-158 to D-163.
- Before any real Google work: get Google's written guidance on the third-party policy path (E13-01), then build the adapter behind `BusinessProfileProvider`.

## 5j. Stage 11e — Growth hub (done)

- **Growth hub** (`/growth`, feature flag `FEATURE_GROWTH`): channels per brand, cross-service plans, per-service metrics with sources, the asset rights register, activity, and usage with estimated provider costs.
- Provider prices in `config/growth.php` are placeholders and nothing is charged. Module `Growth`. Decisions D-164 to D-169.

## 5k. Stage 12 — Release hardening (done)

- **End-to-end journeys**: `cd apps/web && pnpm e2e` runs Playwright against a real API on its own database (`autocanvas_e2e`) with the queue inline and providers simulated — sign-in → Growth hub, WhatsApp reply, website release + rollback, review reply after approval and consent (D-172). Start Laragon first.
- **Error reporter**: install `sentry/sentry-laravel` is done; it stays off until `SENTRY_LARAVEL_DSN` is set (Sentry or self-hosted GlitchTip). No PII is sent; errors carry only the `request_id` tag (D-171).
- **Health & metrics**: `GET /api/v1/health/live` and `/ready` are public (ready probes database, cache, queue, storage); `/api/v1/health/metrics` needs `Authorization: Bearer <MONITORING_METRICS_TOKEN>` and returns 404 when no token is set (D-174). A scheduler heartbeat runs each minute.
- **Security headers** are set-if-absent on every response (D-173). `composer audit` is clean after patching Symfony to v8.2.2 and Guzzle to 8.8.1 (D-177).
- **Privacy (self-serve)**: `GET /workspaces/{w}/privacy/export` (`privacy.export`) exports WhatsApp contacts, form submissions, UGC creators and GBP reviews; `DELETE /workspaces/{w}/privacy/{type}/{record}` (`privacy.delete`) erases one record. Both audited; owners inherit, admins hold the keys (D-175).
- **Rollback drill**: migrations reverse cleanly on MySQL 8.4 (every `down()` drilled on a scratch database); a kill-switch rehearsal test proves each feature flag off returns 404 and health/privacy still serve (D-176). Decisions D-171 to D-177.

## 6. Continuing with Claude Code

`CLAUDE.md` at the repo root holds the project rules. On the new machine, open Claude Code in `D:\autocanvas` and start with:

> Read `docs/HANDOFF.md`, `docs/DEVELOPMENT_PLAN.md` and the latest entries in `docs/DECISIONS.md`. Check `git log` and `git status`, then start the next stage in the plan. Run all checks and ask before committing or pushing.
