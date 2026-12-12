# Architecture

## 1. Architectural decision

Start with a **modular monolith**: one Laravel application with explicit bounded contexts, internal interfaces and asynchronous workers. Keep the React web application separate. Extract services only when operational scaling, team ownership or fault isolation provides a measurable reason.

This minimizes distributed-systems overhead during the initial build while preserving service boundaries for future extraction.

## 2. Baseline technology

| Layer | Standard | Notes |
|---|---|---|
| Web | React 19.x, Vite 8.x, TypeScript | SPA; generated API types |
| UI | Tailwind CSS + accessible primitive components | tokens in `Design.md` |
| Server state | TanStack Query | cache, retries and invalidation |
| Client UI state | Zustand or React Context | transient UI state only |
| Forms | React Hook Form + Zod | align validation with API contract |
| API | Laravel 13, PHP 8.5 | REST/JSON, `/api/v1` |
| Browser auth | Laravel Sanctum session/cookie | same-site cookies and CSRF |
| DB | MySQL 8.4 LTS | relational source of truth |
| Queue/cache/locks | Redis 7.4 LTS | separate queue/cache namespaces |
| Realtime | Laravel Reverb or equivalent | notifications/job progress; polling fallback |
| Files | S3-compatible object storage | private by default, signed download URLs |
| Search | MySQL full-text initially | dedicated search service when justified |
| Observability | OpenTelemetry-compatible logs/metrics/traces | provider correlation IDs |
| CI/CD | GitHub Actions or equivalent | automated test, scan, build and deploy |

Pin exact supported patch versions during scaffold and keep lockfiles committed. Recheck official release information at kickoff.

## 3. System context

```mermaid
flowchart TB
  U[Users: creators, teams, agencies, clients] --> WEB[React Web App]
  WEB --> API[Laravel API / Modular Monolith]
  API --> DB[(MySQL)]
  API --> REDIS[(Redis)]
  API --> OBJ[(S3-compatible Object Storage)]
  API --> RT[Realtime Gateway]
  REDIS --> WORKERS[Queue Workers]
  WORKERS --> SOCIAL[Social Platform Connectors]
  WORKERS --> AI[AI Provider Gateway]
  WORKERS --> MEDIA[Media Processing / Generation]
  WORKERS --> DISC[Discovery & Research Sources]
  SOCIAL --> NETWORKS[Meta · LinkedIn · TikTok · YouTube · X · Threads · Pinterest · Other approved sources]
  AI --> PROVIDERS[OpenAI · Anthropic · Gemini · Media/Voice/Search Providers]
  API --> PAY[Payment / Billing Providers]
```

## 4. Bounded contexts / modules

| Context | Owns | Must not own |
|---|---|---|
| Identity & Access | users, sessions, MFA, organizations, memberships, roles, permissions | business content decisions |
| Workspace & Brand | workspaces, brands, profiles, knowledge, rules | platform tokens |
| Social Connections | provider connections, OAuth lifecycle, accounts, capabilities | content editorial state |
| Social Hub & Discovery | normalized feed items, source provenance, search/trend snapshots, saved items | external raw credentials |
| Content & Campaigns | briefs, content, versions, variants, assets, campaigns | provider publish retries |
| Publishing | destination jobs, attempts, schedules, reconciliation and external IDs | authoring/version editing |
| Community Inbox | conversations, messages, assignments, moderation actions | account connection secrets |
| Analytics | metric definitions, observations, snapshots, reports | raw provider auth |
| AI Gateway | provider/model routing, prompts, generation jobs, usage metering | brand ownership policy (consume approved context) |
| Automation | workflows, policies, runs, approval gates and action dispatch | bypassing domain permission checks |
| Billing | plans, subscriptions, entitlements, credit/usage ledgers, invoices | provider model-specific secrets |
| Audit & Notifications | audit events, in-app notifications, delivery records | source-of-truth business state |

Modules interact through application services/interfaces and domain events, not by reaching into another module's private tables. Materialized read models may support the feed/dashboard.

## 5. Internal code organization

Recommended Laravel organization:

```text
apps/api/app/
├── Modules/
│   ├── Identity/       ├── Workspaces/      ├── Brands/
│   ├── SocialConnections/                 ├── SocialHub/
│   ├── Discovery/      ├── Content/         ├── Media/
│   ├── Publishing/     ├── Inbox/           ├── Analytics/
│   ├── AI/             ├── Automation/      ├── Billing/
│   ├── Audit/          └── Notifications/
├── Shared/
│   ├── Auth/           ├── Tenancy/         ├── Http/
│   ├── Jobs/           ├── Events/          └── Observability/
└── Providers/
```

Within a module use a consistent structure: `Domain/` (entities, value objects, policies, domain events), `Application/` (commands, queries, services, DTOs), `Infrastructure/` (Eloquent, provider clients, repositories), `Http/` (controllers, requests, resources). Avoid adding layers mechanically for trivial CRUD; preserve boundaries without ceremony.

Recommended web structure:

```text
apps/web/src/
├── app/                 # router, providers, app shell
├── features/            # feed, brands, studio, calendar, inbox, analytics...
├── components/          # shared primitives and composed components
├── design-system/       # tokens, themes, component docs
├── lib/                 # API client, errors, formatters, permissions
├── hooks/
├── stores/              # transient client state only
└── types/               # generated API types; do not hand-edit
```

## 6. Request and async flow

1. Browser request uses authenticated session, CSRF protection and active workspace context.
2. Middleware resolves identity and workspace membership; policies authorize each resource/action.
3. Controllers validate input and invoke application services.
4. A database transaction writes state and a transactional outbox event.
5. Outbox dispatcher publishes jobs to Redis after commit.
6. Workers perform external calls with timeout, rate-limit awareness, idempotency, retry and reconciliation.
7. Provider response is normalized and saved with raw metadata redacted of secrets.
8. UI receives events by Reverb or refreshes status via API.

Never call slow third-party APIs synchronously in the user's request path when the operation can be queued.

## 7. Event and job contracts

Events should be versioned and contain identifiers, not copied secrets or full sensitive payloads. Examples:

- `workspace.created.v1`
- `brand.profile.updated.v1`
- `social.connection.authorized.v1`
- `social.connection.revoked.v1`
- `content.version.created.v1`
- `content.approval.requested.v1`
- `publishing.destination.queued.v1`
- `publishing.destination.completed.v1`
- `publishing.destination.failed.v1`
- `ai.generation.requested.v1`
- `ai.generation.completed.v1`
- `automation.run.started.v1`
- `automation.run.blocked.v1`
- `billing.usage.recorded.v1`

Job payloads should be small and reference persisted records. Include `workspace_id`, job ID, correlation ID and idempotency key where relevant. Avoid passing provider tokens through queue payloads.

## 8. API and frontend contract

- REST JSON under `/api/v1`.
- OpenAPI is the contract; generate typed client and request/response types.
- Use explicit resource DTOs; do not expose Eloquent models directly.
- Standard error shape: `code`, `message`, `details`, `request_id`.
- Cursor pagination for feeds and time-ordered streams; page pagination may be used for small admin lists.
- API responses include capability/action availability where relevant.
- Breaking API changes update OpenAPI and versioning policy.

## 9. Data and tenancy patterns

- MySQL is source of truth for durable application state.
- Use UUIDv7 or ULID for public identifiers; ID secrecy is not authorization.
- All tenant-owned rows include `workspace_id` and composite indexes begin with workspace ID where useful.
- A user's personal workspace follows the same authorization path as organization workspaces.
- Redis is non-authoritative; cache misses must not lose business data.
- S3 object keys are opaque and tenant-scoped; never use user filenames as raw object keys.
- Maintain an outbox and immutable usage/audit ledger for important transitions.

## 10. Search, feed and ranking

Begin with MySQL full-text and indexed metadata filters. Introduce a dedicated search index when feed volume, ranking or text-query latency requires it. Feed ranking is a versioned service with transparent feature definitions and offline evaluation datasets. Store item provenance, collection timestamp, canonical source URL, source type and freshness.

Avoid recommendations based on sensitive personal attributes. Provide user controls to reset or tune personalization.

## 11. Reliability patterns

- transactional outbox;
- idempotent job handlers;
- per-provider circuit breaker/backoff;
- provider-specific rate-limit buckets;
- bounded retries with dead-letter handling;
- reconciliation after ambiguous external outcomes;
- per-destination publish state;
- graceful degradation if discovery, analytics or AI providers are unavailable;
- feature flags for rollout and emergency disablement.

## 12. Scale-out path

Potential future extraction candidates: media processing, AI generation, connector workers, discovery ingestion and analytics pipeline. Extract only after measured queue contention, deployment independence, throughput or ownership constraints justify the operational cost.

## 13. Growth service domains

The complete bounded-context map now also includes:

- `LocalPresence`: Google Business Profile account/location management, location sync, profile changes, posts/media and policy-gated capability checks.
- `Reputation`: Google review ingestion/search/summary/reply draft, explicit consent, approval and moderation-state reconciliation.
- `WhatsApp`: WABA/phone onboarding, contacts, consent/suppression, conversation inbox, templates, flows, messages, webhook events and billing.
- `WebsiteStudio`: website projects, briefs, page/CMS revisions, themes, domains, forms, deployment releases and maintenance.
- `UGC`: creator records, campaigns, briefs, agreements/releases, rights grants, deliverables, revisions, approvals and payouts.
- `SocialAutomation`: social-specific trigger/action catalogues and policy evaluation built on the shared workflow engine.

These modules reuse workspace/brand, asset, notification, billing, integration, audit and automation foundations. Cross-module orchestration communicates through public application services/events; it must not reach into another module's tables or bypass its policy evaluator. See `docs/SERVICE_INTEGRATION_MATRIX.md` and the service-specific specifications.

## 14. External side-effect classes

Classify side effects before enabling automation:
- **Social publish/interaction:** connector capabilities, approved versions, account eligibility, duplicate protection.
- **Google Business Profile:** separate third-party policy gate; no automatic end-client use of the shared provider project unless the compliant access path is confirmed in writing. Autopilot disabled by default.
- **WhatsApp send:** consent/suppression, template approval, provider messaging window/limits, quality and cost checks.
- **Website release:** owner authorization, domain verification, build isolation, security checks and rollback target.
- **UGC distribution:** rights/license validation for exact channel, territory, duration, paid use and derivative form.

All side effects must be idempotent, auditable and reconciled.
