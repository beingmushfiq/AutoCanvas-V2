# AutoCanvas — Development Plan

Prepared 12 Dec 2026 from development pack v1.1. This plan orders the work; the pack documents remain the specification.

## 0. What the pack gives us, and what's missing

**Gives:** product scope (18 modules), architecture (Laravel 13 modular monolith + React 19/Vite 8 SPA), data model, OpenAPI 3.1 draft, security/testing/deployment rules, backlog epics E00–E18, roadmap phases 0–7.

**Gaps to close before or during Phase 0:**
- OpenAPI has no auth (register/login/logout/verify/reset/MFA), health, invitations, memberships or roles endpoints. These must be added before they're implemented (contract-first rule).
- No CI provider, hosting region, or secret manager chosen (X-006).
- No first social connector chosen (X-003).
- This machine: PHP 8.5.13 and Composer 2.11 present; **Docker and pnpm missing**; Node is 26 (the pack's baseline is 24 LTS).

## 1. Delivery stages

Each stage ends with a demo-able, tested, mergeable result. Stages follow the pack's roadmap. External approvals (Meta, Google, TikTok, WhatsApp) start in week 1 and run in parallel. They never block foundation work.

### Stage 0 — Repository & toolchain (E00) — ✅ done 12 Dec 2026
- Monorepo: `apps/api`, `apps/web`, `packages/api-client`, `contracts`, `docs` (this pack moves here), `infrastructure`, `scripts`.
- Pin PHP 8.5 / Node LTS / MySQL 8.4 / Redis 7.4; lockfiles committed.
- Tooling: Pint + Larastan (PHP), ESLint + Prettier + `tsc` (web), Spectral (OpenAPI lint).
- CI pipeline: lint → static analysis → tests → OpenAPI lint → client generation drift check → secret/dependency scan.
- `scripts/bootstrap` that works on a clean machine.

**Exit:** clone → bootstrap → all checks green on a PR.

### Stage 1 — API & web foundations (E01, E03) — ✅ done 12 Dec 2026
- Laravel `/api/v1` group, `health/live` and `health/ready`, standard error envelope, request-ID/correlation middleware, structured JSON logs.
- OpenAPI → TypeScript generation (`openapi-typescript` + `openapi-fetch`) into `packages/api-client`.
- React app shell: router (TanStack Router or React Router), TanStack Query, Tailwind with tokens from `Design.md`, light/dark/system theme toggle, 248/72 px sidebar with the 18 grouped modules (unbuilt ones shown as "coming soon", with no false affordances), top bar with workspace/brand switchers, error boundary, and loading/empty/error/forbidden/offline states.
- Design-system primitives on Radix (or React Aria): button, field, select, dialog, drawer, toast, tabs, menu, command palette shell; axe tests.

### Stage 2 — Identity & tenancy (E02) — ✅ done 12 Dec 2026
- Sanctum SPA cookie auth, registration, email verification (Mailpit), password reset, session list/revoke, rate limits, no account enumeration.
- MFA (TOTP + recovery codes); required for owners/admins.
- Personal workspace on signup; organizations, invitations (hashed tokens), memberships, roles/permissions using the pack's permission keys.
- Tenancy layer: `workspace_id` on every tenant row; workspace resolved from membership; policies deny by default; 404 for cross-tenant records.
- Audit log (append-only) and notifications foundation.
- **Cross-tenant negative test suite**, run in CI for every resource from now on.

**Exit = Phase 0 exit:** protected routes, tenant isolation suite green, staging deploy.

### Stage 3 — Brands & media (E04) — ✅ done 13 Dec 2026
- Brand CRUD, versioned profiles (identity, voice, audience, pillars, products, verified/prohibited claims, rules, competitors).
- Private media library: S3-compatible storage (MinIO locally), upload validation (magic bytes, size, type), opaque keys, signed URLs, renditions via a queued job.
- Approval flow for extracted facts (pending/approved).

### Stage 4 — Connector framework & first connector (E05) — ✅ done 13 Dec 2026 (test network; first real connector pending app review)
- `ProviderConnector` interface, provider catalogue, OAuth start/callback with single-use state and PKCE, envelope-encrypted tokens, refresh locks, revocation.
- Per-account capability registry; backend re-checks capability before acting; UI renders from capability data.
- **Fixture connector** with success, denied, rate-limited, revoked, malformed and partial scenarios, plus a contract test harness.
- First real connector, chosen by app-review readiness (see questions).

### Stage 5 — Content & publishing (E06): first end-to-end slice — ✅ done 14 Dec 2026 (sandbox publishing to the test network)
- Content items → immutable versions → destination variants → approvals bound to a version, with material-change invalidation.
- Calendar (month/week/list), timezone-aware scheduling, publish drawer with destination summary.
- Transactional outbox, idempotency keys, publish locks, per-destination state machine, reconciliation, unknown-outcome handling (never retry blindly).

**Exit = Phase 1 exit:** workspace → brand → connect test account → draft → variant → approve → schedule → publish (sandbox) → reconcile.

### Stage 6 — Feed & discovery (E07) — ✅ done 14 Dec 2026 (RSS/Atom feeds and connected test-network accounts; public discovery providers pending)
Normalized feed items with provenance, ingestion jobs, cursors, dedupe, filters, saved items, ranking v1 (transparent features), "Why am I seeing this?", SSRF-safe URL fetcher. The feed becomes the default landing page.

### Stage 7 — AI gateway & studio (E08) + billing ledger core (E12-01/02)
`AiProvider` contract, text adapters (OpenAI, Anthropic, Gemini), BYOK (encrypted, test/rotate/delete), price metadata with verified timestamps, reservation → run → reconcile → append-only ledger, brand-context assembler, versioned prompts, prompt-injection evaluations. The usage ledger is built here because no AI job may run without a billing route.

### Stage 8 — Inbox, collaboration, analytics (E09, E10)
Comments, mentions, tasks, notification preferences; inbox schema and capability map; metric dictionary with source and freshness; dashboards that distinguish "unavailable", "zero" and "not comparable"; exports.

### Stage 9 — Automation & autonomy (E11, then E17)
Workflow JSON schema, run/step state machine with leases, policy evaluator for Assistant/Copilot/Autopilot, hard stops, caps, quiet hours, dry run, kill switch. Then social automation recipes on the same engine.

### Stage 10 — Commercial platform (E12 remainder)
Plans/entitlements service, payment adapter, verified webhooks, subscription lifecycle, agency/client hierarchy, white-label.

### Stage 11 — Growth services (E13–E16, E18), each behind its own feature flag
- WhatsApp (consent ledger, webhooks, templates, inbox, then campaigns/flows).
- Website Studio (brief, sitemap, constrained block editor, CMS, preview, then isolated deploy adapter, domains, rollback).
- UGC (invited creators, briefs, rights grants, deliverable review; payouts deferred).
- GBP & Reviews: fixture-backed UI and adapter now; **no live API calls until written Google policy clearance** (X-010).
- Cross-service orchestration last.

## 2. Cross-cutting rules applied at every stage
- Contract first: update `openapi.yaml`, regenerate the client, then implement.
- Every endpoint: policy test + cross-tenant negative test.
- Every external side effect: idempotency key, audit event, capability + permission re-check in the worker, reconciliation.
- Every screen: loading/empty/error/forbidden/stale states, keyboard and axe checks.
- Fixtures always labelled; never shown as live data.
- Decisions recorded in `docs/DECISIONS.md` in the same PR.

## 3. Parallel non-code workstreams (owner = you/business)
Meta app (FB/IG/Threads/WhatsApp) registration and review · LinkedIn/TikTok/YouTube/X developer access · Google GBP API access + written policy guidance · hosting/region/data residency · payment provider per market · legal (terms, privacy, DPA, creator agreements).

## 4. Kickoff decisions (confirmed 12 Dec 2026)
| Topic | Decision |
|---|---|
| Approach | Production foundation first, in roadmap order (no throwaway prototype) |
| Repository | New monorepo at `D:\autocanvas`; this pack is copied into its `docs/`, `contracts/`, `infrastructure/` |
| Local environment | Docker Desktop + the pack's compose file (MySQL 8.4, Redis 7.4, Mailpit), plus MinIO for storage; pnpm |
| Node | Pin Node 24 LTS (`.nvmrc`, `engines`, CI) |
| First connector | Fixture adapter only; the real network is chosen once an app review is under way |
| Git/CI | GitHub (private repo) + GitHub Actions |
| Languages | English at first, all strings through i18n from day one; Bangla added before launch |

Default technical choices (changeable): React Router, Radix primitives + Tailwind, `openapi-typescript`/`openapi-fetch`, Pest for PHP tests, Vitest + Playwright for web.

## 5. Proposed first sprint
E00-01…04, E01-01…05, E02-01…06, E03-01…03, as recommended by the pack.
