# Recommended Repository Structure

Use a monorepo initially. Keep domain boundaries explicit and keep generated client artifacts reproducible.

```text
autocanvas/
├── apps/
│   ├── api/                         # Laravel application
│   │   ├── app/
│   │   │   ├── Modules/
│   │   │   │   ├── Identity/{Domain,Application,Infrastructure,Http}/
│   │   │   │   ├── Tenancy/{Domain,Application,Infrastructure,Http}/
│   │   │   │   ├── Brands/{Domain,Application,Infrastructure,Http}/
│   │   │   │   ├── SocialConnections/{Domain,Application,Infrastructure,Http}/
│   │   │   │   ├── Feed/{Domain,Application,Infrastructure,Http}/
│   │   │   │   ├── Content/{Domain,Application,Infrastructure,Http}/
│   │   │   │   ├── Publishing/{Domain,Application,Infrastructure,Http}/
│   │   │   │   ├── Inbox/{Domain,Application,Infrastructure,Http}/
│   │   │   │   ├── Analytics/{Domain,Application,Infrastructure,Http}/
│   │   │   │   ├── AI/{Domain,Application,Infrastructure,Http}/
│   │   │   │   ├── Automation/{Domain,Application,Infrastructure,Http}/
│   │   │   │   ├── Billing/{Domain,Application,Infrastructure,Http}/
│   │   │   │   └── Audit/{Domain,Application,Infrastructure,Http}/
│   │   │   ├── Http/                 # controllers, requests, resources, middleware
│   │   │   ├── Jobs/
│   │   │   ├── Policies/
│   │   │   └── Providers/
│   │   ├── database/migrations/
│   │   ├── routes/
│   │   └── tests/{Unit,Feature,Contract}
│   └── web/                          # React + Vite + TypeScript
│       └── src/
│           ├── app/                  # router, providers, shell
│           ├── components/           # reusable primitives
│           ├── features/             # feed, brands, studio, calendar, inbox...
│           ├── hooks/
│           ├── lib/                  # API client, auth, telemetry
│           ├── styles/               # tokens/themes
│           ├── i18n/
│           └── tests/
├── packages/
│   └── api-client/                   # generated typed client
├── contracts/
│   └── openapi.yaml
├── docs/
│   ├── adr/
│   └── runbooks/
├── infrastructure/
├── scripts/
├── Design.md
├── START_HERE.md
├── README.md
└── .env.example
```

## Backend domain rules

- Each module follows `Domain/`, `Application/`, `Infrastructure/` and `Http/` subdirectories as justified by complexity.
- Domain code owns its invariants and state transitions.
- Other domains depend on public application services/events, not internal Eloquent details.
- Avoid circular domain dependencies. A small set of shared primitives may live in a clearly governed `Shared` namespace.
- Connector adapters translate provider-specific payloads into canonical domain commands/events.
- Queue jobs carry identifiers and re-load authorized state; do not serialize secrets or stale permission decisions into jobs.

## Frontend feature rules

- Features own their routes, API calls, components and feature-specific tests.
- Shared components are presentational/accessibility primitives, not repositories for business logic.
- API responses are typed from the OpenAPI contract.
- Do not keep OAuth tokens or provider secrets in browser storage.
- Global state should be limited to session, tenant/brand selection, theme, notifications and other genuinely shared state.

## Growth rule

Extract a domain into a separate service only after measurable throughput, scaling, deployment isolation, team ownership or fault-containment requirements justify the operational cost.

### Growth service modules

Add service folders as the modular monolith grows:

```text
app/Modules/
  LocalPresence/{Domain,Application,Infrastructure,Http}/
  Reputation/{Domain,Application,Infrastructure,Http}/
  WhatsApp/{Domain,Application,Infrastructure,Http}/
  WebsiteStudio/{Domain,Application,Infrastructure,Http}/
  UGC/{Domain,Application,Infrastructure,Http}/
  SocialAutomation/{Domain,Application,Infrastructure,Http}/
```

Place provider clients in module `Infrastructure/Providers`; keep canonical domain commands/events provider-neutral. Use separate queue names/worker pools for media builds, WhatsApp events, GBP sync, website build/deploy and UGC media processing. Never execute website-provided code in the main API/worker process.
