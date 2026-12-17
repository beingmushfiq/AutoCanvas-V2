# AutoCanvas

**AutoCanvas is a social media operating system:** one workspace to discover content, manage brands, create and approve posts, and publish them reliably across connected social accounts.

This repository contains the code (`apps/`, `packages/`) and the full product and engineering specification (`docs/`, `contracts/`, `Design.md`).

> **Continuing on another machine?** Read [`docs/HANDOFF.md`](docs/HANDOFF.md) first. It explains the current state, how to set up a new Windows machine, and exactly what to do next.

## Status

Development follows the 12-stage plan in [`docs/DEVELOPMENT_PLAN.md`](docs/DEVELOPMENT_PLAN.md).

| Stage | Scope | Status |
|---|---|---|
| 0 | Repository, toolchain, CI | ✅ Done |
| 1 | API and web foundations, app shell | ✅ Done |
| 2 | Identity, workspaces, roles, tenant isolation | ✅ Done |
| 3 | Brands (versioned profiles) and media library | ✅ Done |
| 4 | Connector framework, simulated "Test Network" | ✅ Done |
| 5 | Content, approvals, scheduling, reliable publishing | ✅ Done |
| 6 | Feed and discovery | 🚧 In progress (see [`docs/HANDOFF.md`](docs/HANDOFF.md)) |
| 7–11 | AI studio, inbox, analytics, automation, growth services | Not started |

Real social networks are not connected yet. All connected-account features use the **AutoCanvas Test Network**, a simulated provider that is clearly labelled and disabled in production.

## Tech stack

| Layer | Technology |
|---|---|
| API | Laravel 13 on PHP 8.5, Sanctum (cookie auth), Fortify (2FA), Pest, PHPStan level 8, Pint |
| Web | React 19, Vite 8, TypeScript, Tailwind v4, Radix, TanStack Query, React Router, react-i18next |
| Contract | OpenAPI 3.1 (`contracts/openapi.yaml`), typed client in `packages/api-client` |
| Data | MySQL 8.4, Redis 7.4, SeaweedFS (S3-compatible) for media |
| Tooling | Node 24 LTS, pnpm 12, Docker Desktop, GitHub Actions |

## Repository layout

```
apps/api            Laravel API, organised by module (app/Modules/<Module>)
apps/web            React app, organised by feature (src/features/<feature>)
packages/api-client Generated TypeScript client for the API contract
contracts/          OpenAPI contract (source of truth for the API)
docs/               Specifications, decisions (DECISIONS.md), plan, handoff
infrastructure/     Docker Compose for local services
scripts/            Bootstrap scripts for Windows and macOS/Linux
```

## Quick start (Windows)

Prerequisites: PHP 8.5, Composer 2, Node 24 LTS, pnpm 12 (`corepack enable pnpm`), Docker Desktop (running), Git.

```powershell
git clone https://github.com/beingmushfiq/AutoCanvas-V2.git D:\autocanvas
cd D:\autocanvas
powershell -ExecutionPolicy Bypass -File scripts/bootstrap.ps1
```

The bootstrap starts MySQL, Redis, Mailpit and SeaweedFS in Docker, installs dependencies, creates `apps/api/.env`, runs migrations, creates the media bucket and generates the API client. On macOS/Linux use `./scripts/bootstrap.sh`.

Then run these, each in its own terminal:

| What | Command | URL |
|---|---|---|
| API | `cd apps/api; php artisan serve` | http://localhost:8000 |
| Web app | `pnpm --filter @autocanvas/web dev` | http://localhost:5173 |
| Queue worker | `cd apps/api; php artisan queue:work --queue=default,media,publishing,feeds,ai,sync,automation,whatsapp,website` | — |
| Scheduler | `cd apps/api; php artisan schedule:work` | — |
| Email (Mailpit) | runs in Docker | http://localhost:8025 |

Optional demo data: `cd apps/api; php artisan db:seed`. The fictional, local-only demo accounts are listed in `apps/api/database/seeders/DatabaseSeeder.php`.

## Checks

Run all of these before committing:

| Check | Command |
|---|---|
| JS, contract and web tests | `pnpm check` (format, lint, typecheck, build, tests, OpenAPI lint) |
| PHP | `cd apps/api; composer check` (Pint, PHPStan, Pest on SQLite) |
| PHP on MySQL (as CI does) | `cd apps/api; $env:DB_CONNECTION='mysql'; $env:DB_DATABASE='autocanvas_test'; php artisan test` |
| Regenerate the API client after changing the contract | `pnpm openapi:generate` |

## How we work

- **Contract first:** change `contracts/openapi.yaml`, regenerate the client, then implement. CI fails if the generated client is out of date.
- **Every workspace endpoint is tenant-isolated** and added to `apps/api/tests/Feature/Tenancy/CrossTenantIsolationTest.php`.
- **Decisions** go in [`docs/DECISIONS.md`](docs/DECISIONS.md); finished stages are marked in [`docs/DEVELOPMENT_PLAN.md`](docs/DEVELOPMENT_PLAN.md).
- **No false affordances:** the UI never offers a third-party action the backend can't perform for that account; capability checks are enforced server-side.

## Read these first

1. [`START_HERE.md`](START_HERE.md) — immediate engineering kickoff sequence.
2. [`Design.md`](Design.md) — visual system, UX patterns, navigation and screen behavior.
3. [`docs/ARCHITECTURE.md`](docs/ARCHITECTURE.md) — system boundaries and code organization.
4. [`docs/DATA_MODEL.md`](docs/DATA_MODEL.md) — entities, relationships and tenancy rules.
5. [`docs/API_CONTRACT.md`](docs/API_CONTRACT.md) and [`contracts/openapi.yaml`](contracts/openapi.yaml) — API conventions and initial OpenAPI contract.
6. [`docs/INTEGRATIONS.md`](docs/INTEGRATIONS.md) and [`docs/SERVICE_INTEGRATION_MATRIX.md`](docs/SERVICE_INTEGRATION_MATRIX.md) — connector and cross-service capability strategy.
7. Service specifications: [`LOCAL_PRESENCE_AND_REPUTATION.md`](docs/LOCAL_PRESENCE_AND_REPUTATION.md), [`WHATSAPP_AUTOMATION.md`](docs/WHATSAPP_AUTOMATION.md), [`WEBSITE_STUDIO.md`](docs/WEBSITE_STUDIO.md), [`UGC_CREATION.md`](docs/UGC_CREATION.md), [`SOCIAL_MEDIA_AUTOMATION.md`](docs/SOCIAL_MEDIA_AUTOMATION.md).
8. [`docs/SECURITY.md`](docs/SECURITY.md), [`docs/TESTING.md`](docs/TESTING.md) and [`docs/DEPLOYMENT.md`](docs/DEPLOYMENT.md) — production-quality requirements.
9. [`docs/IMPLEMENTATION_BACKLOG.md`](docs/IMPLEMENTATION_BACKLOG.md) — initial epics and ordered tasks.
10. [`DOCS_INDEX.md`](DOCS_INDEX.md) — complete documentation map.

## Confirmed product decisions

- Product name: **AutoCanvas**; category: **Social Media Operating System**.
- Audience: individuals, creators, professionals, SMBs, enterprises, agencies and clients.
- Commercial model: SaaS subscriptions, usage-based AI credits, BYOK, agency and white-label options.
- Launch ambition: global; country/payment/legal readiness is assessed before enabling each market.
- UX: hybrid social feed and professional operations dashboard; feed is the default landing experience.
- Theme: system-aware automatic light/dark theme with user override and a smooth rounded toggle.
- AI billing: managed platform AI and optional encrypted BYOK.
- Autonomy: Assistant, Copilot and Autopilot modes, scoped and bounded by explicit policies.
- Discovery: broad discovery across authorized public sources and connected accounts; never private-feed scraping or permission bypass.
- Stack: React + Vite + TypeScript; Laravel API; MySQL; Redis; Reverb or equivalent; S3-compatible storage; provider-agnostic AI gateway.
- Multiple organizations, workspaces, brands and accounts per user are required.

## Recommended baseline at kickoff

Use maintained, compatible releases and commit exact lockfiles. At pack preparation, Laravel 13 requires PHP 8.3–8.5; PHP 8.5 is the recommended runtime rather than assuming compatibility with PHP 8.6. React 19.x and Vite 8.x are suitable current frontend baselines. Use a supported Node LTS release (Node 24 LTS is the conservative baseline; validate Node 26 against all dependencies before adopting). MySQL 8.4 LTS is the primary relational database. Redis 7.4 LTS is the queue/cache baseline. Reconfirm patch versions at implementation kickoff and pin them in Docker images and lockfiles.

## Pack contents

- `Design.md` — UI/UX system and screen-level requirements.
- `CHANGELOG.md` — changes introduced in each development-pack version.
- `docs/` — architecture, data model, social integrations, Local Presence/Reviews, WhatsApp, Website Studio, UGC, social automation, AI, security, billing, QA, delivery, operations, risk register, data governance, ADRs and runbooks.
- `contracts/openapi.yaml` — first version of the API contract; extend before implementing each module.
- `infrastructure/docker-compose.dev.yml` — local infrastructure dependencies only.
- `.env.example` — configuration key inventory; no real secrets.
- `reference/AutoCanvas_Master_PRD_v1.1.docx` — founder-approved product requirements baseline including the expanded growth-services portfolio. The v1.0 document is retained for change history.

## Source-of-truth hierarchy

When documents disagree, resolve in this order: (1) latest explicit founder decision, (2) approved PRD change, (3) ADR, (4) module specification, (5) implementation. Record changes in `docs/DECISIONS.md` and update impacted documents in the same pull request.

## Critical rule

Do not build a UI button that implies a third-party action unless the relevant connector capability is currently available for that specific account, authorization scope, app approval status and content type. Capability checks must be enforced by the backend, not only the frontend.
