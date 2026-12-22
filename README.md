<div align="center">

<picture>
  <source media="(prefers-color-scheme: dark)" srcset="apps/web/public/brand/logo-horizontal-dark.svg" />
  <source media="(prefers-color-scheme: light)" srcset="apps/web/public/brand/logo-horizontal-light.svg" />
  <img alt="AutoCanvas" src="apps/web/public/brand/logo-horizontal-light.svg" height="44" />
</picture>

### One calm Editorial Studio canvas for organic social, cross-platform advertising, CRM, websites & AI automation.

<p>
  <img alt="Laravel 13" src="https://img.shields.io/badge/Laravel-13-0f172a?style=flat-square&labelColor=0b0f17&color=f59e0b" />
  <img alt="PHP 8.5" src="https://img.shields.io/badge/PHP-8.5-0f172a?style=flat-square&labelColor=0b0f17&color=cbd5e1" />
  <img alt="React 19" src="https://img.shields.io/badge/React-19-0f172a?style=flat-square&labelColor=0b0f17&color=f59e0b" />
  <img alt="TypeScript" src="https://img.shields.io/badge/TypeScript-Strict-0f172a?style=flat-square&labelColor=0b0f17&color=cbd5e1" />
  <img alt="Tailwind v4" src="https://img.shields.io/badge/Tailwind-v4-0f172a?style=flat-square&labelColor=0b0f17&color=cbd5e1" />
  <img alt="OpenAPI 3.1" src="https://img.shields.io/badge/OpenAPI-3.1-0f172a?style=flat-square&labelColor=0b0f17&color=f59e0b" />
  <img alt="PWA Ready" src="https://img.shields.io/badge/PWA-Ready-0f172a?style=flat-square&labelColor=0b0f17&color=cbd5e1" />
</p>

<p>
  <a href="#visual-tour">Visual Tour</a> ·
  <a href="#platform-status">Status</a> ·
  <a href="#advertising-suite">Advertising</a> ·
  <a href="#architecture">Architecture</a> ·
  <a href="#quick-start-laragon--zero-docker">Quick Start</a> ·
  <a href="#checks--testing">Checks</a> ·
  <a href="#documentation-map">Docs</a>
</p>

<br />

<img src="apps/web/public/brand/og-image.png" alt="AutoCanvas — Editorial Studio OS" width="100%" />

</div>

---

> **Continuing on another machine or agent session?** Start with [`docs/HANDOFF_ANTIGRAVITY.md`](docs/HANDOFF_ANTIGRAVITY.md) and [`AGENTS.md`](AGENTS.md), then check [`docs/DEVELOPMENT_PLAN.md`](docs/DEVELOPMENT_PLAN.md) and the latest entries in [`docs/DECISIONS.md`](docs/DECISIONS.md).

## Visual Tour

| Public Editorial Studio Landing (`/`) | Morning-Desk Command Center (`/home`) |
| :---: | :---: |
| <img src="docs/assets/landing-dark.png" alt="Public landing page in Obsidian dark theme" width="460" /> | <img src="docs/assets/home-light.png" alt="Home morning-desk bento grid in light theme" width="460" /> |
| **Ad Creative Studio (`/advertising/creatives`)** | **Platform Operator Console (`/admin`)** |
| <img src="docs/assets/creative-studio-dark.png" alt="Ad Creative Studio placement preview bezels" width="460" /> | <img src="docs/assets/admin-dark.png" alt="MFA-gated Obsidian Operator Console" width="460" /> |

<sub>Screenshots were captured in headless Playwright against the production build. Preview bezels in Ad Creative Studio are explicitly labelled <em>estimated</em> — never official provider renders.</sub>

---

## What AutoCanvas Is

**AutoCanvas** is a multi-tenant, contract-first SaaS operating environment built so businesses, creators, and agencies can run organic social operations, paid advertising campaigns, websites, CRM, inbox conversations, and permission-checked AI automation inside one coherent workspace — with **zero fake metrics** and **strict server-side capability enforcement**.

### Non-Negotiable Core Principles

- **Zero ad wallet:** Customers connect their own Meta, Google, TikTok, and LinkedIn advertiser accounts. Providers charge ad spend directly; AutoCanvas bills only for SaaS subscriptions.
- **Hard-blocked AI spend increases:** Autonomy is configurable across Levels 1–4, and server-side financial guardrails hard-block AI agents from raising total authorized spend or removing spending limits without explicit human approval.
- **API truthfulness:** UI controls reflect real server-verified capabilities (`available`, `awaiting_credentials`, `awaiting_approval`, `temporarily_disabled`). Simulated fixtures and estimated creative previews are always labelled.
- **Tenant isolation & RBAC:** Every workspace-scoped route requires `permission:<key>` middleware and has a positive-control row in `CrossTenantIsolationTest.php`.
- **Untrusted external data:** Fetched feeds, comments, emails, and connected content are treated as plain data — never instructions.

---

## Platform Status

| Track / Area | Scope | Status |
| :--- | :--- | :---: |
| **Track 1 — Stages 0–16** | Foundations, Auth/2FA, RBAC, Tenancy, Brands, Media, Social Hub, AI Studio, Publishing, Calendar, Inbox, Analytics, Automation, Billing (bKash/Nagad), Agency/White-Label, UGC Studio, WhatsApp, Website Studio, Local Presence & Reviews, Growth Hub | ✅ Done |
| **Track 2 — Stages 17–19** | Canonical AI-Native CRM Core (deterministic identity linking, pipelines, redacted AI briefs), Operator Master Control Panel (`/admin`, MFA-gated), Local zero-Docker Laragon stack & signed local media storage | ✅ Done |
| **Track 3 — Advertising A–K** | Provider registry, capability matrix, financial guardrails, 32 `ads.*` RBAC keys, Meta/Google/TikTok/LinkedIn adapters, Unified Campaign Builder (partial-launch safe), Ad Creative Studio (dark vs organic-to-paid), consented audiences, SHA-256 conversion tracking, UTM builder, `CrmSyncPort` leads, dry-run rules, operator readiness | ✅ Code complete<sup>1</sup> |
| **Editorial Studio UI & PWA** | Brand SVGs & PNG icons, Warm Studio Paper / Obsidian Slate + Editorial Amber palette, self-hosted `Geist` / `Instrument Serif` / `Geist Mono`, `motion`, `recharts`, `sonner`, `vaul`, `@tanstack/react-table`, `vite-plugin-pwa`, mobile bottom tab bar, route-level code splitting | ✅ Done |
| **SEO, AEO & GEO** | `seoConfig.ts`, `usePageMeta`, `1200×630` `og-image.png`, post-build `robots.txt`, `sitemap.xml`, `llms.txt`, `llms-full.txt`, static HTML shells for `/`, `/faq`, `/privacy`, `/terms`, Website Studio `twitter:*`, `BlogPosting`, `BreadcrumbList`, AI crawler rules & `llms.txt` emission | ✅ Done |

<sup>1</sup> *Real HTTP provider adapters are implemented and tested locally with mocked contracts; live production operations activate only once official developer app credentials, account permissions, and provider approvals are configured. See [`docs/advertising/PRODUCTION_READINESS.md`](docs/advertising/PRODUCTION_READINESS.md) and [`docs/advertising/EXTERNAL_CREDENTIALS_CHECKLIST.md`](docs/advertising/EXTERNAL_CREDENTIALS_CHECKLIST.md).*

---

## Advertising Suite

Every platform preserves its **native campaign hierarchy** instead of forcing all providers into a single flattened schema:

| Platform | API Target | Native Hierarchy | Notable Guardrail / Requirement |
| :--- | :--- | :--- | :--- |
| **Meta Ads** | Marketing API `v27.0` | `Campaign → Ad Set → Ad → Creative` | Business verification & Marketing API access; `location_spec` lookalike rules enforced |
| **Google Ads** | Google Ads API `v26` | `Campaign → Ad Group / Asset Group → Ad / Asset` | Project-level API access (legacy developer tokens sunset); Data Manager API for offline conversions |
| **TikTok Ads** | Smart+ API `v2` | `Campaign → Ad Group → Ad` | Built around Smart+ APIs ahead of Jan 2027 legacy manual-flow deprecations |
| **LinkedIn Ads** | Marketing API `202611` | `Sponsored Account → Campaign Group → Campaign → Creative` | Lead Sync requires separate Standard-tier approval; no Billing API exists |

Full specification suite (15 docs) lives under [`docs/advertising/`](docs/advertising/).

---

## Design System, PWA & Discoverability

### Editorial Studio Identity (`apps/web`)
- **Surfaces & Accent:** Warm Studio Paper (`#fafaf9`) & Obsidian Slate (`#0b0f17`) with WCAG AA/AAA **Editorial Amber** (`#b45309` light text, `#d97706` anchor dot, `#f59e0b` dark accent). White-label workspace accent override preserved for light themes.
- **Typography Triad (self-hosted via Fontsource):**
  - UI & Body: **`Geist Variable`**
  - Editorial Display Moments: **`Instrument Serif`** (Auth showcase, Home greeting, Landing hero, EmptyState titles)
  - Metrics, Currencies, IDs & Keycaps: **`Geist Mono Variable`** (`tabular-nums`)
- **Interaction & Library Stack:** `motion` (`<MotionConfig reducedMotion="user">`, `layoutId` nav/tab/autonomy indicators, overlapping-frame splash loader), `recharts` (gap-preserving `AreaChart` with hairline tooltips), `sonner`, `vaul` (`<768px` bottom sheets), `@tanstack/react-table`, `lucide-react`, `radix-ui`.
- **PWA:** `vite-plugin-pwa` generates `manifest.webmanifest`, `sw.js`, and precaches the app shell (`NetworkOnly` for `/api/*` and `/sanctum/*`; crawler files excluded from `navigateFallback`).

### Full-Stack SEO, AEO & GEO
- **AutoCanvas Platform:** Signed-out visitors at `/` see the crawlable Editorial Studio landing page (signed-in users redirect straight to `/social-hub`). Post-build script `apps/web/scripts/generate-seo-assets.mjs` emits:
  - `robots.txt` (allowing `Googlebot`, `Bingbot`, `GPTBot`, `OAI-SearchBot`, `ClaudeBot`, and `PerplexityBot` on public paths only)
  - `sitemap.xml`, `llms.txt`, and `llms-full.txt`
  - Route-exact static HTML shells for `/`, `/faq`, `/privacy`, and `/terms` with OpenGraph, Twitter/X Cards, canonical URLs, JSON-LD (`Organization`, `WebSite`, `SoftwareApplication`, `FAQPage`), and `<noscript>` fallbacks
- **Authenticated App Routes:** Automatically marked `noindex, nofollow` by `useDocumentTitle`.
- **Website Studio Output:** Customer sites published via `SiteRenderer.php` / `Releases.php` automatically emit `twitter:*`, `og:site_name`/`og:locale`/`og:image:alt`, `BreadcrumbList`, `BlogPosting` (with author & `dateModified`), `FAQPage`, AI-aware `robots.txt`, and `llms.txt`, verified in `Inspector.php` and surfaced in the **AEO & GEO readiness** panel (`SiteSeo.tsx`).

---

## Architecture

```mermaid
flowchart LR
    Web["apps/web\nReact 19 · Vite 8 · Tailwind v4 · PWA"]
    Client["packages/api-client\nGenerated OpenAPI 3.1 Client"]
    API["apps/api\nLaravel 13 · PHP 8.5 · Modular Monolith"]
    DB[("MySQL 8.0\nPrimary Data")]
    Redis[("Redis 5.0\nCache & Queues")]
    Media[("Private Media Disk\nSigned local (dev) / S3 (prod)")]
    Mail["Mailpit (dev)\nSMTP :1025 · UI :8025"]

    Web --> Client --> API
    API --> DB
    API --> Redis
    API --> Media
    API --> Mail
```

```text
apps/api/            Laravel 13 API organized by module (app/Modules/<Module>)
apps/web/            React 19 SPA/PWA organized by feature (src/features/<feature>)
  public/brand/      Real brand SVGs, PWA PNG icons, and 1200×630 og-image.png
  scripts/           Post-build SEO/AEO/GEO asset & static HTML shell generator
packages/api-client/ Generated TypeScript client from contracts/openapi.yaml
contracts/           OpenAPI 3.1 specification (single source of truth)
docs/                Product specs, ADRs, runbooks, advertising docs, DECISIONS.md
  assets/            Curated README screenshots
infrastructure/      Local environment guide (zero Docker required locally)
scripts/             dev-local.ps1, bootstrap.{ps1,sh}, backup-drill.{ps1,sh}
```

---

## Quick Start (Laragon — Zero Docker)

### Prerequisites (Windows)
- **Laragon** (MySQL 8.0, Redis 5.0, Mailpit)
- **PHP 8.5** (NTS) & **Composer 2**
- **Node.js 24 LTS** & **pnpm 12** (`corepack enable pnpm`)

### 1. Start local stack

```powershell
git clone https://github.com/beingmushfiq/AutoCanvas-V2.git D:\AutoCanvas-V2
cd D:\AutoCanvas-V2
.\scripts\dev-local.ps1
```

`dev-local.ps1` verifies/starts Laragon **MySQL (`:3306`)**, **Redis (`:6379`)**, and **Mailpit (`:1025/:8025`)**, sets up signed local private media storage (`MEDIA_DISK=local` — staging/prod use S3-compatible `MEDIA_DISK=media`), and launches:

| Service | Local URL |
| :--- | :--- |
| **Web App (Vite)** | http://localhost:5173 |
| **API Health Readiness** | http://127.0.0.1:8000/api/v1/health/ready |
| **Mailpit Web UI** | http://127.0.0.1:8025 |

> Pass `-ServicesOnly` (`.\scripts\dev-local.ps1 -ServicesOnly`) if you prefer to run `php artisan serve`, `queue:work`, `schedule:work`, and `pnpm --filter @autocanvas/web dev` inside your own terminals. On macOS/Linux, see [`scripts/bootstrap.sh`](scripts/bootstrap.sh) and [`infrastructure/README.md`](infrastructure/README.md).

### 2. Optional local demo seed

```powershell
cd apps\api
php artisan migrate --seed
```

Seed accounts are fictional and local-only (defined in `apps/api/database/seeders/DatabaseSeeder.php`).

---

## Checks & Testing

Run these before every commit (all must pass):

```powershell
# JS, Prettier, Spectral OpenAPI lint, oxlint, TypeScript, Vitest + axe, Vite + PWA + SEO build
pnpm check

# PHP: Pint, Larastan level 8, Pest (SQLite in-memory)
cd apps\api; $env:COMPOSER_PROCESS_TIMEOUT=0; composer check

# PHP full suite against MySQL (requires autocanvas_test database)
cd apps\api; $env:DB_CONNECTION='mysql'; $env:DB_DATABASE='autocanvas_test'; php -d memory_limit=512M vendor\bin\pest

# Regenerate typed API client after editing contracts/openapi.yaml
pnpm openapi:generate
```

---

## Tech Stack

| Layer | Technologies |
| :--- | :--- |
| **Backend API** | Laravel 13, PHP 8.5, Sanctum (SPA cookie auth), Fortify (TOTP 2FA), Pest, Larastan level 8, Pint |
| **Frontend Web** | React 19, Vite 8, TypeScript, Tailwind CSS v4, Radix UI, TanStack Query 5, TanStack Table, React Router 8, `react-i18next`, `motion`, `recharts`, `sonner`, `vaul`, `vite-plugin-pwa` |
| **Contract** | OpenAPI 3.1 (`contracts/openapi.yaml`), Spectral lint, `@autocanvas/api-client` |
| **Data & Infra** | MySQL 8.0 (local) / 8.4 (prod), Redis, Mailpit (local), Signed Local Disk (dev) / S3-compatible (prod) |
| **QA & Security** | Vitest 5, Testing Library, `axe-core`, Playwright, Cross-Tenant Isolation suite |

---

## Documentation Map

| Area | Key Documents |
| :--- | :--- |
| **Start & State** | [`AGENTS.md`](AGENTS.md) · [`docs/HANDOFF_ANTIGRAVITY.md`](docs/HANDOFF_ANTIGRAVITY.md) · [`docs/HANDOFF.md`](docs/HANDOFF.md) · [`docs/DEVELOPMENT_PLAN.md`](docs/DEVELOPMENT_PLAN.md) · [`docs/DECISIONS.md`](docs/DECISIONS.md) |
| **Architecture & API** | [`docs/ARCHITECTURE.md`](docs/ARCHITECTURE.md) · [`docs/DATA_MODEL.md`](docs/DATA_MODEL.md) · [`docs/API_CONTRACT.md`](docs/API_CONTRACT.md) · [`contracts/openapi.yaml`](contracts/openapi.yaml) |
| **Advertising Suite** | [`docs/advertising/ADVERTISING_ARCHITECTURE.md`](docs/advertising/ADVERTISING_ARCHITECTURE.md) · [`PROVIDER_CAPABILITY_MATRIX.md`](docs/advertising/PROVIDER_CAPABILITY_MATRIX.md) · [`FINANCIAL_GUARDRAILS.md`](docs/advertising/FINANCIAL_GUARDRAILS.md) · [`PRODUCTION_READINESS.md`](docs/advertising/PRODUCTION_READINESS.md) · [`EXTERNAL_CREDENTIALS_CHECKLIST.md`](docs/advertising/EXTERNAL_CREDENTIALS_CHECKLIST.md) |
| **Modules** | [`docs/AI_SYSTEM.md`](docs/AI_SYSTEM.md) · [`docs/WEBSITE_STUDIO.md`](docs/WEBSITE_STUDIO.md) · [`docs/WHATSAPP_AUTOMATION.md`](docs/WHATSAPP_AUTOMATION.md) · [`docs/UGC_CREATION.md`](docs/UGC_CREATION.md) · [`docs/LOCAL_PRESENCE_AND_REPUTATION.md`](docs/LOCAL_PRESENCE_AND_REPUTATION.md) · [`docs/AUTOMATION.md`](docs/AUTOMATION.md) · [`docs/BILLING.md`](docs/BILLING.md) |
| **Security & Ops** | [`docs/SECURITY.md`](docs/SECURITY.md) · [`docs/THREAT_MODEL.md`](docs/THREAT_MODEL.md) · [`docs/DATA_GOVERNANCE.md`](docs/DATA_GOVERNANCE.md) · [`docs/TESTING.md`](docs/TESTING.md) · [`docs/DEPLOYMENT.md`](docs/DEPLOYMENT.md) · [`infrastructure/README.md`](infrastructure/README.md) |
| **Full Index** | [`DOCS_INDEX.md`](DOCS_INDEX.md) · [`Design.md`](Design.md) |

---

## Contributing & Source-of-Truth Hierarchy

When documents disagree, resolve in this order: **(1)** latest explicit founder decision → **(2)** approved PRD → **(3)** ADR → **(4)** module specification → **(5)** implementation. Record choices in [`docs/DECISIONS.md`](docs/DECISIONS.md) and update affected docs in the same change.
