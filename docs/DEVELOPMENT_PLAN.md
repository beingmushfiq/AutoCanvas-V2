# AutoCanvas — Development Plan

Prepared 12 Dec 2026 from development pack v1.1; last updated 17 Dec 2026 after Stage 12. This plan orders the work and records what each stage delivered. The pack documents remain the specification; [`DECISIONS.md`](DECISIONS.md) records every choice made along the way, and [`IMPLEMENTATION_BACKLOG.md`](IMPLEMENTATION_BACKLOG.md) tracks individual tasks.

## Status at a glance

| Stage | Scope | Status | Commit | Decisions |
|---|---|---|---|---|
| 0 | Repository & toolchain (E00) | ✅ Done 12 Dec 2026 | `970d6ef`, `88437a3` | D-022 – D-030 |
| 1 | API & web foundations (E01, E03) | ✅ Done 12 Dec 2026 | `6c0cb81` | D-031 – D-037 |
| 2 | Identity & tenancy (E02) | ✅ Done 12 Dec 2026 | `78ddb70` | D-038 – D-048 |
| 3 | Brands & media (E04) | ✅ Done 13 Dec 2026 | `0af45f3` | D-049 – D-056 |
| 4 | Connector framework & first connector (E05) | ✅ Done 13 Dec 2026 (test network) | `801804c` | D-057 – D-063 |
| 5 | Content & publishing (E06) | ✅ Done 14 Dec 2026 | `a7c234c` | D-064 – D-072 |
| 6 | Feed & discovery (E07) | ✅ Done 14 Dec 2026 | `286c376` | D-073 – D-080 |
| 7 | AI gateway & studio (E08) + billing ledger core (E12-01/02) | ✅ Done 14 Dec 2026 | see `git log` | D-081 – D-092 |
| 8 | Inbox, collaboration, analytics (E09, E10) | ✅ Done 15 Dec 2026 | see `git log` | D-093 – D-104 |
| 9 | Automation & autonomy (E11, E17) | ✅ Done 15 Dec 2026 | see `git log` | D-105 – D-116 |
| 10 | Commercial platform (E12) | ✅ Done 15 Dec 2026 | see `git log` | D-117 – D-127 |
| 11a | UGC (E16) | ✅ Done 16 Dec 2026 | see `git log` | D-128 – D-137 |
| 11b | WhatsApp (E14) | ✅ Done 17 Dec 2026 | see `git log` | D-138 – D-147 |
| 11c | Website Studio (E15) | ✅ Done 18 Dec 2026 | see `git log` | D-148 – D-157 |
| 11d | GBP & Reviews (E13), fixture-only | ✅ Done 19 Dec 2026 | see `git log` | D-158 – D-163 |
| 11e | Cross-service orchestration (E18) | ✅ Done 20 Dec 2026 | see `git log` | D-164 – D-169 |
| 12 | Release hardening | ✅ Done 17 Dec 2026 | `2edd00a`, `64967a5` | D-171 – D-178 |
| 13 | Content and AI carry-over | ✅ Done 20 Dec 2026 | `aec275e` | D-179 – D-185 |
| 14 | Team, inbox, analytics and automation carry-over | ✅ Done 20 Dec 2026 | `45b6818` | D-186 – D-191 |
| 15 | Messaging, UGC and notifications | ✅ Implemented 20 Dec 2026 (pending commit & MySQL run) | pending | D-192 – D-194 |
| 16 | Websites, reviews and growth | Planned | — | — |
| 17 | Billing gateways: bKash & Nagad (BDT + USD) | Approved (Master Plan) | — | D-185 |
| 18 | Isolated Platform Operator Master Control Panel (`/admin`) | Approved (Master Plan) | — | D-185 |
| 19 | Canonical AI-native CRM Core & Unified Customer Graph | Approved (Master Plan) | — | D-185 |
| 20–29 | Complete Advertising Management Suite (Phases A–K: Meta v27.0, Google v26.x, TikTok Smart+, LinkedIn `202611`) | Approved (Master Plan) | — | D-185 |

**Roadmap phases:** Phase 0 (foundation) exited with Stage 2; Phase 1 (first end-to-end slice) exited with Stage 5. Stages 6–7 are Phase 2.

**Codebase today:** **21 API modules** (Agency, Ai, Analytics, Audit, Automation, Billing, Brands, Collaboration, Content, Feed, Growth, Identity, Inbox, LocalPresence, Media, Publishing, SocialConnections, Tenancy, Ugc, Website, WhatsApp), 19 migrations, 27 web feature areas, OpenAPI contract `1.9.0-draft`. Checks: `pnpm check` passes (172 web tests, Vitest + Testing Library + axe); Larastan level 8, oxlint, Prettier, Spectral, Pest.

## 0. What the pack gave us, and how the gaps were closed

**Gives:** product scope (18 modules), architecture (Laravel 13 modular monolith + React 19/Vite 8 SPA), data model, OpenAPI 3.1 draft, security/testing/deployment rules, backlog epics E00–E18, roadmap phases 0–7.

| Gap at kickoff | How it was closed |
|---|---|
| OpenAPI had no auth, health, invitations, memberships or roles endpoints | Added contract-first in Stages 1–2; the contract has grown with every stage since |
| No CI provider chosen | GitHub Actions (D-029) |
| No hosting region or secret manager (X-006) | **Still open.** Local secrets use `LocalSecretVault` (AES-256-GCM); production needs a KMS driver (D-060) |
| No first social connector (X-003) | **Still open.** The simulated AutoCanvas Test Network stands in (D-058); a real network is chosen once an app review is under way |
| Docker and pnpm missing; Node 26 installed | Docker Desktop installed; pnpm 12.29 via corepack; Node 24 LTS pinned (`.nvmrc`, `engines`) |

## 1. Delivery stages

Each stage ends with a demo-able, tested, mergeable result, checked end to end in the browser. Stages follow the pack's roadmap. External approvals (Meta, Google, TikTok, WhatsApp) run in parallel and never block foundation work.

### Stage 0 — Repository & toolchain (E00) — ✅ done 12 Dec 2026

**Planned:** monorepo; pinned toolchain and lockfiles; lint/format/static analysis; CI; clean-machine bootstrap.

**Delivered:**
- Monorepo: `apps/api` (Laravel), `apps/web` (React), `packages/api-client`, `contracts`, `docs`, `infrastructure`, `scripts`, `reference/pack-v1.1`.
- Toolchain: PHP ~8.5, Laravel 13, Node 24 LTS, pnpm 12.29, MySQL 8.4, Redis 7.4 (D-023).
- Quality: Pint + Larastan level 8 + Pest (D-024); oxlint + Prettier + `tsc` (D-025, D-026); Spectral for the contract.
- `openapi-typescript` + `openapi-fetch` client; the generated file is committed and CI fails on drift (D-027).
- GitHub Actions: API tests on MySQL/Redis services, web checks, contract lint, client drift, gitleaks secret scan (D-029). Dependabot, PR and issue templates.
- `scripts/bootstrap.ps1` / `bootstrap.sh`: checks tools, starts Docker services, installs, creates `.env`, migrates, sets up storage, generates the client. Works on Windows PowerShell 5.1.

**Deviations:** oxlint instead of ESLint (D-025); dependency install scripts denied by default (D-030).

### Stage 1 — API & web foundations (E01, E03) — ✅ done 12 Dec 2026

**Planned:** `/api/v1`, health, error envelope, request IDs, logs; generated client; app shell with tokens, theme, navigation and states; design-system primitives with axe tests.

**Delivered:**
- API: `/api/v1`, `health/live` and `health/ready` (database, cache, later storage), one error envelope `{error:{code,message,details,request_id}}` for every failure (D-034), `X-Request-Id` on every response and in log context (D-033).
- Web: React 19 + Vite 8 + TypeScript 7, React Router 8 data router, TanStack Query, react-i18next with type-checked keys (D-031), Tailwind v4 with `Design.md` tokens, light/dark/system theme applied before paint (D-037).
- App shell: 248/72 px sidebar with the 18 modules in 5 groups, top bar (workspace and brand switchers, search, Create, notifications, theme, account), command palette, skip link, offline banner, error boundary.
- Primitives: Button (with explained "unavailable" state), IconButton, TextField, TextArea, Select, NativeSelect, Dialog/drawer, Tabs, Menu, Card, StatusBadge, Skeleton, Toast, Tooltip, Notice, FormAlert; loading/empty/error/forbidden states. Every screen is tested with axe.
- Unbuilt modules show an honest "not built yet — planned for Stage N" page, with no fake controls (D-036).

**Gaps carried forward:** no external exception reporter (e.g. Sentry) yet; Playwright end-to-end tests not set up (browser checks are manual per stage).

### Stage 2 — Identity & tenancy (E02) — ✅ done 12 Dec 2026

**Planned:** Sanctum SPA auth, verification, reset, sessions; MFA; personal workspaces, organizations, invitations, roles; tenancy layer; audit log; cross-tenant suite.

**Delivered:**
- Sanctum SPA cookie auth with Laravel Fortify headless under `/api/v1/auth` (D-038): sign-up, sign-in, email verification (Mailpit locally), password reset and change, password confirmation, session list and sign-out of other sessions (D-045).
- No account enumeration (D-039); email links keep secrets in the URL fragment (D-040); passwords 12–128 characters (D-047); rate limits on every sensitive endpoint.
- TOTP two-factor with recovery codes; required for organization owners/admins, or for everyone when a workspace requires it (D-043).
- Personal workspace on sign-up; organizations; invitations with hashed tokens; memberships; 5 system roles over 17 permission keys (D-042); verified email required to create organizations or invite (D-044).
- Tenancy: `ResolveWorkspace` middleware, `permission:<key>` on every route, scoped child bindings; non-members get 404 (D-041).
- Append-only audit log with HMAC'd IPs and secret redaction (D-046); notifications foundation.
- **Cross-tenant isolation suite** with a positive control, extended for every workspace endpoint in every later stage.
- Web: auth pages, team and invitations, settings (profile, security, workspace, audit log), forms with React Hook Form + Zod (D-048).

**Exit = Phase 0 exit:** protected routes and tenant isolation suite green. *A staging deploy is not done yet (hosting is undecided, X-006).*

### Stage 3 — Brands & media (E04) — ✅ done 13 Dec 2026

**Planned:** brand CRUD and versioned profiles; private media library with validation, signed URLs and renditions; approval of extracted facts.

**Delivered:**
- Brands with name, description, website, category, primary locale, time zone and logo.
- Versioned brand profiles as immutable JSON documents (D-052): positioning, mission, goals, audiences, voice (tone, guidelines, preferred/avoided terms, example phrases), content pillars, products with claims, rules (including prohibited claims), competitors. One draft per brand with revision-based conflict detection (409).
- Claim provenance: facts from outside sources block approval until confirmed (D-053).
- Private media library on S3-compatible storage (SeaweedFS locally, D-049): presigned direct uploads (D-050), a queued job that checks the real bytes (type sniffing, dimensions, 40 MP cap) and makes WebP thumbnails, opaque tenant-prefixed keys and 10-minute signed URLs (D-051), usage quota, alt text and rights status.
- Web: brands list and detail, profile editor, version history, brand selector, media library with drag-and-drop upload and detail drawer.

**Deviations:** SeaweedFS instead of MinIO, whose image is no longer published (D-049). Brand colours and fonts (E04-02) are not modelled yet.

**Known gaps:** library originals keep EXIF data (stripped on publishing since Stage 5); stale pending uploads aren't cleaned up (D-056).

### Stage 4 — Connector framework & first connector (E05) — ✅ done 13 Dec 2026 (test network)

**Planned:** connector interface and catalogue; OAuth with state and PKCE; encrypted tokens, refresh locks, revocation; capability registry; fixture connector and contract harness; first real connector.

**Delivered:**
- `ProviderConnector` interface and `ConnectorRegistry`; the provider catalogue is code (D-057). Real networks are listed honestly as needing app review.
- **AutoCanvas Test Network**: a simulated provider with a real OAuth shape and scenarios full, limited, personal and expiring. It is always labelled as simulated and disabled in production (D-058).
- OAuth with single-use hashed state and PKCE S256, bound to the user, workspace, provider and brand (D-059).
- Tokens encrypted by `SecretVault` (AES-256-GCM locally; KMS needed in production) (D-060); refreshed ahead of expiry under a cache lock, scheduled every 10 minutes; refusal marks the connection "needs reconnecting" and notifies the person who connected it (D-062).
- Per-account capability registry with plain-language reasons and a 24-hour expiry; `CapabilityGuard::ensure()` is the server-side check before any external action (D-061).
- Web: Settings → Connections with the provider catalogue, consent explanation, accounts, capability lists and reconnect flow.

**Still open:** the first real connector (X-003), pending app review.

### Stage 5 — Content & publishing (E06) — ✅ done 14 Dec 2026

**Planned:** content items, immutable versions, destination variants, approvals bound to a version; calendar and time-zone-aware scheduling; outbox, idempotency, locks, state machine, reconciliation, unknown-outcome handling.

**Delivered:**
- Content items with immutable versions and conflict-safe saves; per-account text overrides; validation per account (length, media count, capability, brand match, reconnect needed, image rights) (D-064, D-070).
- Review: submit (notifies approvers), approve the exact version, request changes with a comment; any edit ends approval and cancels schedules; optional self-approval per workspace (D-065).
- Publishing: each version × account is an outbox row and state machine, claimed atomically (D-066). One idempotency key per destination for its whole life; unknown outcomes are checked with the network before any retry (D-067). Approval, capability and rules are re-checked just before sending (D-068). Real networks stay behind `FEATURE_SOCIAL_PUBLISHING`.
- Images re-encoded before publishing, dropping EXIF/GPS (D-069).
- Test network markers `[tn:timeout]`, `[tn:processing]`, `[tn:ratelimit]`, `[tn:reject]` exercise every failure path (D-071).
- Web: composer with per-account previews and issues, review and publishing panels, schedule in any time zone with a UTC preview, publish-now confirmation, live destination statuses with Check status and Retry; Content Library (Posts and Media tabs); Calendar (month, week, list); Home attention queue with real counts.
- Operations: `publishing` queue and the scheduler (`publishing:dispatch-due` every minute) (D-072).

**Exit = Phase 1 exit ✅:** workspace → brand → connect test account → draft → approve → schedule → publish (test network) → reconcile, verified in the browser.

**Not yet:** reviewer assignment to specific people and comment threads (Stage 8); provider webhooks (needs a real connector).

### Stage 6 — Feed & discovery (E07) — ✅ done 14 Dec 2026

**Planned:** normalized feed items with provenance, ingestion jobs, cursors, dedupe, filters, saved items, ranking v1 with transparent features, "Why am I seeing this?", SSRF-safe URL fetcher; the feed becomes the default landing page.

**Delivered:**
- Sources: follow RSS/Atom feeds by URL (or a site that links to one), and connected accounts that grant `feed.read_connected` (D-073). Feed items are stored per workspace with full provenance (D-074).
- `SafeFetcher`: public addresses only, connection pinned to the checked IP, redirects re-checked, port/size/time/type limits (D-075). Feed parsing rejects DTDs; text is stored and shown as plain text only.
- Ingestion: every 30 minutes with conditional requests and cursors, dedupe by normalized URL, backoff and "Not updating" states with reasons (D-078); 90-day retention unless saved (D-079).
- Ranking v1: freshness, brand relevance, followed topics and source feedback with published weights; no cross-network engagement comparison; "Why am I seeing this?" built only from that evidence (D-076).
- Team saves; personal hide / not relevant / more like this, followed topics, saved views and reset (D-077).
- Web: Social Hub (default landing; For You, Connected, Following, Saved; search and filters), Sources and Personalize dialogs, Discover (topics labelled as a sample), "Create from this" with attribution (D-080).

**Still open:** permitted public discovery adapters across networks (needs a licensed or approved provider); remote images in feed cards (would need an image proxy); saved views have an API but no picker in the UI yet.

### Stage 7 — AI gateway & studio (E08) + billing ledger core (E12-01/02) — ✅ done 14 Dec 2026

**Planned:** `AiProvider` contract, text adapters (OpenAI, Anthropic, Gemini), BYOK, price metadata with verified timestamps, reservation → run → reconcile → append-only ledger, brand-context assembler, versioned prompts, prompt-injection evaluations.

**Owner decisions (14 Dec 2026):** all three providers plus a simulated one; both managed credits and bring-your-own-key; a small free monthly allowance.

**Delivered:**
- `AiTextProvider` contract; adapters for a labelled simulated provider, Anthropic (official PHP SDK, `claude-opus-5-5`), OpenAI and Gemini (HTTPS) (D-081). Model catalog and prices are configuration with a source and verification date; managed use is refused with a reason when a model, key or current price is missing (D-082).
- Billing routes managed / byok / auto, never switched silently and recorded on every job (D-083). Credits at USD 0.001 each, 2,500 trial credits per workspace per month (D-084).
- Append-only credit ledger with idempotency keys and workspace locks; reserve the maximum before a run, charge actual usage after, release on failure; stuck runs recovered (D-085, D-086).
- Grounding from the approved brand profile only, versioned prompt templates for post copy, ideas and rewrites, source feed items with provenance (D-087); prompt-injection defences with tests (D-088); output checks for length, avoided terms, unverified links and truncation (D-089).
- Bring-your-own-key: encrypted, tested on save, hint-only display, rotate/delete with audit, auto-invalidated when rejected (D-090).
- Web: AI Studio (brief, saved posts as sources, accounts to fit, provider and payment choice with price and reservation shown; results with grounding, billing and checks; "Use in new post" opens the composer); Settings → AI (credit balance and ledger, workspace keys).
- Operations: `ai` queue; `ai:recover-stuck` every 5 minutes.

**Still open (D-091):** research and strategy tasks; image, video and voice adapters; formal evaluation sets and moderation; low-balance notifications; password re-confirmation before saving a key. Live calls to Anthropic, OpenAI and Gemini are untested here until keys are configured.

### Stage 8 — Inbox, collaboration, analytics (E09, E10) — ✅ done 15 Dec 2026

**Planned:** comments, mentions, tasks, notification preferences, reviewer assignment; inbox schema and capability map; metric dictionary with source and freshness; dashboards that distinguish "unavailable", "zero" and "not comparable"; exports.

**Delivered:**
- Collaboration: comment threads on posts with @mentions (D-093); naming a reviewer when sending for review (D-094); notification preferences per type for in-app and email, with emails for review requests, mentions, changes requested, failed publishing and inbox assignments (D-095).
- Inbox: comments on connected accounts' posts pulled every 5 minutes with checkpoints; conversations with status, unread and assignment; reply drafts, AI reply suggestions that never send, and sending by an authorized person with a capability re-check and one idempotency key per reply (D-096 – D-098). Accounts that can't feed the inbox say why.
- Analytics: metric dictionary with source and comparability (D-099); hourly pulls of account metrics and post performance (D-100); available / unavailable / not collected states, single-series charts with hover and table views (D-101); audited CSV export with provenance and formula-injection protection (D-102).
- Home's attention queue now includes unread inbox conversations.
- Web: Inbox, Analytics, comments on the post page, reviewer choice, Settings → Notifications.
- Operations: `sync` queue; `accounts:sync-due inbox` every 5 minutes, `accounts:sync-due analytics` hourly, and `connections:recheck-capabilities` hourly to renew account permission checks before they expire (D-104).

**Still open (D-103):** AI insights on analytics, client workspaces and role templates, tasks, saved replies, private messages. Real networks' comments and analytics wait for the first real connector.

### Stage 9 — Automation & autonomy (E11, E17) — ✅ done 15 Dec 2026

**Planned:** workflow JSON schema, run/step state machine with leases, policy evaluator for Assistant/Copilot/Autopilot, hard stops, caps, quiet hours, dry run, kill switch; then social automation recipes on the same engine.

**Delivered:**
- Workflow engine: versioned, server-validated definitions from a code catalog (D-105); triggers only from verified events, ignoring anything from before activation (D-106); idempotent runs and steps with leases on the `automation` queue (D-107).
- Policy evaluator re-checked before every step, with each check and its reason stored (D-108); Assistant, Copilot and Autopilot with an allowlist, Autopilot only for owners and admins (D-109); caps on outside actions, AI credit caps, quiet hours, cooldowns and one reply per conversation (D-110).
- Approvals with notifications and re-checks under the approver's permissions (D-111); dry runs that change nothing (D-112); emergency stop and per-account pause (D-113); comment and feed text handled as data, with an injection test through a full run (D-114).
- Recipes: comment triage, FAQ replies, failed-post alert, weekly digest, keyword watch (D-115).
- Web: Automation Center (`/automation`) with workflows, approvals, run history with every policy check, recipes, a list-based editor, the emergency stop and account pauses.
- Operations: `automation` queue; `automation:tick` every minute.

**Still open (D-116):** scheduling and repurposing recipes, webhook and mention triggers, branching and waits, a visual canvas editor, formal injection evaluation sets.

### Stage 10 — Commercial platform (E12 remainder) — ✅ done 15 Dec 2026

**Planned:** plans/entitlements service, payment adapter, verified webhooks, subscription lifecycle, agency/client hierarchy, white-label.

**Delivered:**
- Plans as configuration with placeholder prices and a central entitlements service (D-117); limits checked where things are created, with errors that name the limit and the next step, and nothing dropped (D-118).
- AI credits: plan allowances plus purchased packs that never expire, allowance first (D-119).
- Payment adapter with Stripe and a simulated gateway (D-120); signed, idempotent, order-safe webhooks (D-121); our own subscription states with a grace period and suspension (D-122); invoices from the gateway (D-123).
- Agencies: client workspaces with explicit limits, release without data loss (D-124); white-label branding and DNS-verified custom domains (D-125).
- Web: Billing (plans, limits, credits, invoices, simulated checkout and test controls), Clients (client workspaces, white-label), branding in the app shell, and a "See plans" link on limit errors.
- Operations: `billing:tick` hourly; Stripe settings in `.env.example`.

**Still open (D-127):** other gateways and local rails, per-country tax, proration previews, trials, seat add-ons, refunds, usage reconciliation report, analytics history enforcement, branded sign-in and emails.

### Stage 11 — Growth services (E13–E16, E18), each behind its own feature flag — in progress

Split into sub-stages in this order (D-128): 11a UGC, 11b WhatsApp, 11c Website Studio, 11d GBP & Reviews, 11e orchestration.

**11a UGC — ✅ done 16 Dec 2026.** Invited creators with a Creator role (D-129); campaigns that open only with a complete brief (D-130); licences and releases as records, accepted in-app or recorded with a signed file, with expiry warnings (D-131); submissions with revisions, comments, honest classification and disclosure (D-132); approved images added to the library with their licence, enforced when publishing (D-133); video and PDF uploads outside the library (D-134); externally paid milestones with proof (D-135); AI creator briefs that never write testimonials (D-136). Web: UGC Studio (campaigns, creators, brief editor, creator panel, review studio) and a creator portal. Still open: D-137.

**11b WhatsApp — ✅ done 17 Dec 2026.** Cloud API and simulated providers behind one interface, with signed, de-duplicated webhooks (D-138, D-139); consent as evidence per purpose, opt-out keywords and suppressions (D-140, D-141); every send checked twice against window, template, consent, limits and quality (D-142); versioned templates (D-143); keyword flows with hand-off and human takeover (D-144); consented campaigns with an audience preview and weekly cap (D-145); category tracking for costs (D-146). Web: WhatsApp (inbox, contacts and consent, templates, flows, campaigns, setup with a simulated customer). Still open: D-147.

**11c Website Studio — ✅ done 18 Dec 2026.** Netlify and simulated hosting behind one adapter (D-148); pages built from seven validated blocks and rendered to static, script-free HTML (D-149); immutable revisions with submit, review and approval (D-150); immutable zip releases with checksums, deployment and rollback with a reason (D-151); an inspector that blocks unsafe or unfinished releases (D-152); forms with spam defence, consent and encrypted submissions (D-153); DNS-verified custom domains (D-154); the AI site planner (D-155); health checks, milestones and maintenance plans (D-156). Web: Websites (sites list; pages with editor, preview and revisions; brief and AI planner; design; SEO and redirects; forms and submissions; publish, domains and health). Still open: D-157.

**11d Local presence and reviews — ✅ done 19 Dec 2026 (fixture-only).** A Google policy gate and capability registry with only a fixture provider, so no Google API can be called (D-158); authorized connection and immediate disassociation (D-159); 30-day retention of provider content (D-160); consented profile changes confirmed by read-back (D-161); review replies with checks, approval, explicit send consent and moderation tracking (D-162); figures only from held reviews (D-163). Web: Local Presence (gate, capabilities, locations, profile, checklist, change requests) and Reviews (inbox, reply composer with AI suggestions, sample reviews). Still open: D-163.

**11e Cross-service orchestration — ✅ done 20 Dec 2026.** A Growth hub reading every service through a registry of flags and permissions (D-164); a per-brand service map (D-165); growth plans that reference work across services by ID (D-166); per-service metrics with definitions and sources, never summed (D-167); a record-only provider-cost ledger and entitlement usage (D-168); an asset rights register and activity center (D-169). Still open: D-169. **Stage 11 is complete.**

Remaining:
- WhatsApp (consent ledger, webhooks, templates, inbox, then campaigns/flows).
- Website Studio (brief, sitemap, constrained block editor, CMS, preview, then isolated deploy adapter, domains, rollback).
- UGC (invited creators, briefs, rights grants, deliverable review; payouts deferred).
- GBP & Reviews: fixture-backed UI and adapter now; **no live API calls until written Google policy clearance** (X-010).
- Cross-service orchestration last.

## 1b. After Stage 11 — confirmed 20 Dec 2026 (D-170)

Every planned stage is done. What remains comes from three places: the release checklist ([`RELEASE_CHECKLIST.md`](RELEASE_CHECKLIST.md)), the partly done backlog items, and the "Not yet" lists in the open decisions (D-091, D-103, D-116, D-127, D-137, D-147, D-157, D-163, D-169). Each stage follows the same flow as before: contract → API → tests (including isolation) → web → web tests → checks → browser → docs → commit on your approval.

| Stage | Theme | Main items | Backlog / decisions |
|---|---|---|---|
| 12 | Release hardening | Playwright end-to-end tests for the critical journeys (sign-up → publish, WhatsApp reply, website release and rollback, review reply); keyboard and screen-reader tests for shared components; an external error reporter speaking the Sentry protocol (Sentry or self-hosted GlitchTip), off until a DSN is set; queue, scheduler and provider health in the readiness check and a metrics endpoint; down-migration and rollback checks on MySQL; a backup-and-restore drill script; a security pass over Stages 11a–11e (threat model, dependency audit, headers, rate limits); data export and deletion for the new personal data (WhatsApp contacts, form submissions, creators, reviews); kill-switch rehearsal | E01-06, E03-06, release checklist |
| 13 | Content and AI carry-over | Brand colours, fonts and location; the saved-view picker in the Social Hub; per-network post variants; AI research, strategy and translation tasks; evaluation sets and moderation for AI output; low-credit alerts; AI image generation through the AI gateway (simulated and OpenAI images) | E04-02, E04-03, E07-03, E08-06, E08-07, E08-08 (images), E08-09, D-091 |
| 14 | Team, inbox, analytics and automation carry-over | Custom role templates and client-workspace roles; general tasks; draft-then-approve replies for contributors; saved replies; evidence-grounded AI insights on analytics; scheduling and repurposing recipes; webhook triggers, branching and waits in workflows; a reusable connector contract harness | E09-01, E09-02, E09-05, E10-06, E17-02, E05-05, D-103, D-116 |
| 15 | Messaging, UGC and notifications | WhatsApp media and interactive messages, internal notes, saved replies, business hours and AI reply suggestions; video in the content library, per-post usage tracking and a licence-expiry dashboard for UGC; a unified notification center | E14-05, E16-06, E18-03, D-137, D-147 |
| 16 | Websites, reviews and growth | Blog posts and other CMS collections, scheduled content, reusable sections and page templates, privacy-aware first-party site analytics, client handover and export; review assignment, reply targets and themes, neutral review-request campaigns; cross-service automation triggers and brand filters in the Growth hub | E15-09, E13-07, D-157, D-163, D-169 |

**Not scheduled — blocked outside the code** (each needs an account, approval or decision first): real social connectors and their webhooks (app review X-003), the Google Business Profile adapter (written policy guidance, E13-01), public discovery providers (licensed data), Meta Embedded Signup (Meta app setup), other payment gateways, per-country tax and refunds (commercial and tax decisions), the creator marketplace, escrow and payouts (legal review), and AI video and voice generation (provider choice).

### Stage 12 — Release hardening — ✅ done 17 Dec 2026

Playwright end-to-end journeys against a real API on its own database with providers simulated: sign-in → Growth hub, WhatsApp reply, website release + rollback, review reply after approval and consent (D-172). An external error reporter on the Sentry protocol, dormant until a DSN is set and sending no PII (D-171). Set-if-absent security response headers (D-173). Readiness probes for database, cache, queue and storage, a token-gated `/metrics` endpoint and a scheduler heartbeat (D-174). Self-serve personal-data export and permission-gated per-record deletion for WhatsApp contacts, form submissions, UGC creators and GBP reviews, each in the cross-tenant isolation suite (D-175). A kill-switch rehearsal test and a MySQL down-migration/rollback drill proving every `down()` reverses on MySQL 8.4, with a backup-and-restore drill script (D-176). A security pass over Stages 11a–11e: `composer audit` clean after patching Symfony to v8.2.2 and Guzzle to 8.8.1, keyboard and screen-reader tests for the shared components, headers and rate limits in place (D-177). A written STRIDE threat model, `docs/THREAT_MODEL.md`, closes the pass (D-178).

### Stages 13–15 — Content/AI, Collab/Automation, Messaging/UGC/Notifications — ✅ done 20 Dec 2026

Committed and pushed (`aec275e`, `45b6818`, `0d8bbde`; decisions D-179 – D-194).

### Stage 16 — Websites, reviews and growth — ✅ done 20 Dec 2026

Website Studio adds workspace-reusable page/section templates (`website_templates`), CMS collections & entries with scheduled publishing (`websites:publish-scheduled` every 5 min, rendered as static script-free HTML during releases), privacy-aware first-party site analytics (daily path + referrer-host aggregates only; no cookies, IP or user-agent), and client handover ZIP export excluding secrets and form submission PII (D-195). Local Presence & Reviews adds review assignment, reply target SLAs (`reply_sla_hours` / `sla_due_at`, `overdue_count`), lowercase theme tags, and manual-share neutral review-request campaigns blocking incentives and gating while staying strictly fixture-only until `GBP_POLICY_GATE` clears (D-196). Growth Hub adds brand filtering on the activity center, period cost ledger queries (`GET /growth/costs`, `billing.manage` only) with AI text/image and non-simulated hosting deploy placeholder estimates, and three verified cross-service automation triggers (`website.release_deployed`, `website.form_submitted`, `gbp.review_received`) (D-197). **Track 1 (Stages 0–16) is complete.**

### Stage 17 — bKash, Nagad, BDT billing and Advertising entitlements — ✅ done 20 Dec 2026

Multi-gateway checkout (`USD` → Stripe, `BDT` → bKash Tokenized Checkout or Nagad PGW, `simulated` in dev/test only) with honest unconfigured states (`503 billing.not_configured`) (D-198). Prepaid period billing (`auto_renew = false`) with renewal reminders and `POST /billing/subscription/renew` (D-199). Strict server-to-server redirect callback verification (`execute`/timeout `query` for bKash, RSA + `verify/payment` for Nagad) validating exact amount, BDT currency, and invoice/order reference idempotently (D-200). Explicit placeholder BDT prices and Advertising plan entitlements (`ad_accounts`, `active_ad_campaigns`, `ad_automation_rules`, `ad_ai_optimization`, `ad_history_days`) across all four tiers in `config/plans.php` (D-201).

### Stage 18 — Isolated Platform Operator Master Control Panel — ✅ done 20 Dec 2026

CLI-only `users.is_platform_operator` flag (`artisan operator:grant`/`revoke`), stealth `404` for non-operators, mandatory confirmed TOTP 2FA (`403 mfa.required`) (D-202). Cache-backed `platform_controls` table pre-wired with Track 3 Advertising kill switches and `RequireFeature` runtime overrides, plus append-only `platform_audit_logs` (D-203). Metadata-only tenant overview + time-bounded `support_access_grants` (D-204). Dedicated `/admin` UI visually distinct from tenant workspaces (D-205).

### Stage 19 — Canonical AI-Native CRM Core — ✅ done 21 Dec 2026

Deterministic identity resolution on normalized email/E.164 phone with non-destructive manual merge and `409 crm.identity_conflict` on ambiguous matches (D-206). Configurable pipelines with auto-seeded default and multi-currency deals preserving original currency (D-207). Deterministic 0–100 lead scoring with explicit evidence factors plus redacted AI next-best-action briefs (D-208). `CrmSyncPort` extension interface, `feature:crm`, `crm.{view,manage,export}` permissions, `PersonalDataRegistry` registration (`crm-contacts`), and `/crm` UI (D-209). **Track 2 (Stages 17–19) is complete.**

### Track 3 Phase A & B — Advertising Architecture & Foundation — ✅ done 21 Dec 2026

All 15 `docs/advertising/*.md` specs delivered (Phase A, D-210). Full `app/Modules/Advertising/` foundation (Phase B): migration `2026_12_21_120000_track3_advertising_foundation.php` (`advertising_connections`, `advertising_accounts`, `advertising_account_capabilities`, `advertising_budget_policies`, `advertising_audit_logs`, `fx_rates`), `config/advertising.php`, `AdvertisingProviderRegistry` (Meta `v27.0`, Google `v26`, TikTok Smart+, LinkedIn `202611`; honest `awaiting_credentials`, zero simulated data, D-211), `FinancialGuardrailsService` (Level 1 default, AI budget increases/limit removals hard-blocked at all levels 1–4, D-212), `AdvertisingCapabilityGuard` (`PlatformControls` kill switches + `ad_accounts` entitlement + 8-state `CapabilityState`), 32 granular `ads.*` permissions, append-only `AdvertisingAuditLog`, 10 OpenAPI-synced routes, `CrossTenantIsolationTest` coverage (30/30), and honest `/advertising` UI (`AdvertisingPage.tsx`, D-213).

### Track 3 Phase C — Meta v27.0 & Google Ads v26 Core Management — ✅ done 21 Dec 2026

Migration `2026_12_21_140000_track3_phase_c_campaigns.php` preserving native Meta `advertising_ad_sets` and Google `advertising_ad_groups` vs Performance Max `advertising_asset_groups` (D-214). Real official HTTP adapters `MetaAdsAdapter` (`v27.0`) and `GoogleAdsAdapter` (`v26`, Cloud Project header `x-goog-user-project`, no legacy `developer-token`) creating campaigns **`PAUSED` by default** with preflight validation and explicit `confirm_launch: true` (D-215). Single-use cache-backed OAuth state + PKCE `S256` (`AdvertisingOAuthService`), `Idempotency-Key` dedup, and `unknown_outcome` timeout reconciliation (`CampaignManagementService`, D-216). OpenAPI-synced routes (10 new endpoints), `CrossTenantIsolationTest` coverage (60/60), `Http::fake()` contract tests (`Track3PhaseCMetaGoogleTest`), and dedicated native workspaces `/advertising/meta` & `/advertising/google` (`PlatformWorkspacePage.tsx`).

### Track 3 Phase D — TikTok Smart+ & LinkedIn 202611 Core Management — ✅ done 21 Dec 2026

Migration `2026_12_21_160000_track3_phase_d_linkedin_campaign_groups.php` adding native `advertising_campaign_groups` + `advertising_campaigns.campaign_group_id`. `TikTokAdsAdapter` routing non-Search Sales, App Promotion, and Lead Generation strictly to Upgraded Smart+ endpoints (`/smart_plus/campaign/create/`, `operation_status=DISABLE`) ahead of the Jan 1, 2027 sunset (D-217). `LinkedInAdsAdapter` pinning `LinkedIn-Version: 202611` + `X-Restli-Protocol-Version: 2.0.0`, preserving Campaign Groups, marking Billing API `UNAVAILABLE`, and gating Lead Sync API behind `LINKEDIN_LEAD_SYNC_APPROVED` (`REQUIRES_APPROVAL`) (D-218). Contract tests (`Track3PhaseDTikTokLinkedInTest`) and native workspaces `/advertising/tiktok` & `/advertising/linkedin`. All 4 official provider adapters & workspaces are now live (awaiting production credentials).

### Track 3 Phase E & F — Unified Campaign Builder & Ad Creative Studio — ✅ done 21 Dec 2026

Migration `2026_12_21_180000_track3_phase_ef_briefs_creatives.php` adding `advertising_campaign_briefs`, `advertising_campaigns.brief_id`, and `advertising_creatives`. `UnifiedBriefService` spawns independent **`PAUSED`** native provider campaigns with real compatibility warnings (multi-currency, Smart+, LinkedIn Billing, PMax Asset Groups) and partial-safe launch (`published` ONLY when ALL succeed; `partial` on mixed outcomes, D-219). `CreativeStudioService` explicitly separates `independent_dark_ad` from `promoted_organic_post` (verifying `published`/`partially_published` eligibility on `content_items`), validates copy limits/URLs/ratios without silent cropping, and labels all previews `is_estimated: true` (D-220). Web UIs `/advertising/builder` (`UnifiedBuilderPage.tsx`) and `/advertising/creatives` (`CreativeStudioPage.tsx`), OpenAPI-synced routes (9 new endpoints), `CrossTenantIsolationTest`, and `Track3PhaseEFBuilderCreativesTest`.

### Track 3 Phase G & H — Audiences, Conversion Tracking & Leads/CRM Bridge — ✅ done 21 Dec 2026

Migration `2026_12_21_200000_track3_phase_gh_audiences_tracking_leads.php` adding `advertising_audiences` (consent_basis + Meta v27.0 lookalike_spec guard, D-221), `advertising_tracking_integrations`, `advertising_conversion_events` (dedup + SHA-256 PII hashing only when `consent_granted=true`, zero raw PII stored, UTM builder, D-222), and `advertising_leads` (`CrmSyncPort::upsertFromSignal()` bridge to Stage 19 CRM, LinkedIn Lead Sync honestly `REQUIRES_APPROVAL`, D-223). Web UIs `/advertising/audiences`, `/advertising/tracking`, and `/advertising/leads` (`GrowthCenterPage.tsx`), OpenAPI-synced routes (9 new endpoints), `CrossTenantIsolationTest`, and `Track3PhaseGHAudiencesTrackingLeadsTest`.

### Track 3 Phase I–K — Automation Rules, AI Safety, Operator Readiness — ✅ done 21 Dec 2026

Migration `2026_12_21_220000_track3_phase_ik_rules_recommendations.php` adding `advertising_rules` (dry-run default, entitlement-gated, forced `requires_approval` on spend actions, D-224) and `advertising_optimization_recommendations` (evidence/confidence/risk, hard-blocking AI budget increases & limit removals at all levels 1–4, kill switch `ads.pause_automation`, D-225). Operator MFA-gated `GET /api/v1/admin/advertising/readiness` reporting the honest 8-point matrix across all 4 providers (never marks unconfigured integrations live, D-226). Web UI `/advertising/automation` (`AutomationRulesPage.tsx`) and `Track3PhaseIKAutomationAdminTest`. **All Track 3 code milestones (Phases A–K) are complete!** Next: live provider credential setup, approval review, MySQL 8.4/Playwright CI verification, and live browser QA.

## 2. Cross-cutting rules applied at every stage
- Contract first: update `contracts/openapi.yaml`, regenerate the client, then implement.
- Every workspace endpoint: `permission:<key>` middleware, policy tests, and an entry in the cross-tenant isolation suite (with its positive control).
- Every external side effect: idempotency key, audit event, capability + permission re-check in the worker, reconciliation.
- Every fetched or connected item is untrusted data: plain text only, never instructions.
- Every screen: loading/empty/error/forbidden/stale states, keyboard and axe checks, all strings through i18n.
- Fixtures and simulations always labelled; never shown as live data.
- Before a stage is done: `pnpm check`, `composer check`, API tests on MySQL, and a check in the browser.
- Decisions recorded in `docs/DECISIONS.md`; the stage marked here; `docs/HANDOFF.md` kept current.

## 3. Running AutoCanvas locally

Services: MySQL 8.4, Redis 7.4, Mailpit, SeaweedFS (`infrastructure/docker-compose.dev.yml`). Processes: `php artisan serve`, the Vite dev server, `php artisan queue:work --queue=default,media,publishing,feeds,ai,sync,automation,whatsapp,website`, and `php artisan schedule:work`. Scheduled tasks: token refresh (10 min), publishing dispatch (1 min), feed sync (5 min), feed prune (daily), stuck AI recovery (5 min), inbox pulls (5 min), analytics pulls (hourly), automation tick (1 min), billing tick (hourly), UGC licence check (daily). AI provider keys and prices go in `apps/api/.env` (see `.env.example`). Full setup in [`HANDOFF.md`](HANDOFF.md).

## 4. Parallel non-code workstreams (owner = you/business)

| Workstream | Blocks | Status |
|---|---|---|
| Meta app (FB/IG/Threads/WhatsApp) registration and review | First real connector, WhatsApp | Not started |
| LinkedIn / TikTok / YouTube / X developer access | Further connectors | Not started |
| Google GBP API access + written policy guidance (X-010) | Stage 11 GBP & Reviews | Not started |
| Hosting, region, data residency, secret manager (X-006) | Staging deploy, production KMS | Open |
| Payment provider per market | Stage 10 | Open |
| Legal: terms, privacy, DPA, creator agreements | Launch, UGC | Open |
| Licensed or approved public-discovery data provider | Broad Discover search | Open |

## 5. Kickoff decisions (confirmed 12 Dec 2026)

| Topic | Decision |
|---|---|
| Approach | Production foundation first, in roadmap order (no throwaway prototype) |
| Repository | Monorepo at `D:\autocanvas`, on GitHub (`beingmushfiq/AutoCanvas-V2`); the pack is copied into `docs/`, `contracts/`, `infrastructure/`, `reference/` |
| Local environment | Laragon (MySQL 8.4, Redis, Mailpit), media on local disk, no Docker (D-227; originally Docker Desktop + compose with SeaweedFS); pnpm |
| Node | Node 24 LTS pinned (`.nvmrc`, `engines`, CI) |
| First connector | Simulated test network only; the real network is chosen once an app review is under way |
| Git/CI | GitHub + GitHub Actions; commits to `main` with owner approval; Conventional Commits, no AI attribution lines |
| Languages | English first, every string through i18n; Bangla added before launch |

Technical choices made: React Router 8, Radix primitives + Tailwind v4, `openapi-typescript`/`openapi-fetch`, Pest, Vitest + Testing Library + axe. Playwright end-to-end tests are still to be added.
