# AutoCanvas — Development Handoff Pack

**Product:** AutoCanvas — Social Media Operating System  
**Pack version:** 1.1  
**Prepared:** 12 December 2026  
**Product baseline:** `reference/AutoCanvas_Master_PRD_v1.1.docx`

AutoCanvas is a global, multi-tenant brand growth and social operating platform for cross-platform social discovery, brand management, AI-assisted content production, publishing, community management, analytics, Google Business Profile and review management, WhatsApp automation, website development, UGC creation and policy-aware social automation.

This repository holds the AutoCanvas code (`apps/`, `packages/`) together with its specification pack (`docs/`, `contracts/`, `Design.md`). Delivery follows [`docs/DEVELOPMENT_PLAN.md`](docs/DEVELOPMENT_PLAN.md); resolve explicitly marked implementation-time decisions before production release.

## Local development

**Prerequisites:** PHP 8.5, Composer 2, Node 24 LTS (`.nvmrc`), pnpm 12, Docker Desktop.

```bash
# Windows
powershell -ExecutionPolicy Bypass -File scripts/bootstrap.ps1
# macOS / Linux / WSL
./scripts/bootstrap.sh
```

The bootstrap starts MySQL, Redis, Mailpit and SeaweedFS (S3-compatible media storage), installs dependencies, creates `apps/api/.env`, runs migrations, creates the local media bucket and generates the API client.

| Task | Command |
|---|---|
| Run API | `cd apps/api && php artisan serve` (http://localhost:8000) |
| Run web | `pnpm --filter @autocanvas/web dev` (http://localhost:5173) |
| All JS/contract checks | `pnpm check` |
| All PHP checks | `cd apps/api && composer check` (Pint, PHPStan level 8, Pest) |
| Regenerate API client after editing `contracts/openapi.yaml` | `pnpm openapi:generate` |
| Format | `pnpm format` / `cd apps/api && composer format` |
| Run background jobs (email, media, publishing) | `cd apps/api && php artisan queue:work --queue=default,media,publishing` and `php artisan schedule:work` (scheduled posts, token refresh) |
| Read local email | Mailpit at http://localhost:8025 |
| Load demo accounts | `cd apps/api && php artisan db:seed` (accounts and password are listed in `database/seeders/DatabaseSeeder.php`; local only) |

Locally, PHP tests run on in-memory SQLite for speed; CI runs them against MySQL 8.4 and Redis 7.4.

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
