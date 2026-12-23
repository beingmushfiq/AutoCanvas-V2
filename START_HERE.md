# Start Here — Engineering Kickoff

This is the shortest safe path from specification to a running development environment.

## 0. Create the repository

Recommended repository name: `autocanvas`. Use a monorepo so the web client, API, generated contracts, infrastructure and documentation can be versioned together.

```text
autocanvas/
├── apps/
│   ├── api/                 # Laravel 13 application
│   └── web/                 # React + Vite + TypeScript application
├── packages/
│   └── api-client/          # generated TypeScript client/types
├── contracts/openapi.yaml
├── docs/
│   ├── LOCAL_PRESENCE_AND_REPUTATION.md
│   ├── WHATSAPP_AUTOMATION.md
│   ├── WEBSITE_STUDIO.md
│   ├── UGC_CREATION.md
│   ├── SOCIAL_MEDIA_AUTOMATION.md
├── infrastructure/
├── scripts/
├── Design.md
├── README.md
└── .env.example
```

Do not introduce microservices at the start. Keep strong module boundaries inside Laravel and extract a service only when there is measured operational or scaling justification.

## 1. Install the baseline toolchain

- PHP 8.5, Composer 2.x and required Laravel extensions.
- Laravel 13.x.
- Node.js 24 LTS and pnpm (or npm if standardized); validate Node 26 against all dependencies before switching.
- React 19.x, Vite 8.x and TypeScript.
- MySQL 8.4, Redis and Git — on Windows all local services come from Laragon (no Docker).
- Media on local disk in development and an email sandbox (Mailpit, bundled with Laragon).

Pin supported patch versions in deployment images, `composer.lock`, `pnpm-lock.yaml` and CI. Do not use floating `latest` tags in production.

## 2. Boot local dependencies

Start Laragon (Start All) so MySQL, Redis and Mailpit run, then:

```powershell
powershell -ExecutionPolicy Bypass -File scripts/bootstrap.ps1
```

The bootstrap creates the local databases and app user from `scripts/local-db.sql`, creates `apps/api/.env` from `apps/api/.env.example`, migrates and generates the API client. On macOS/Linux run MySQL 8.4, Redis and Mailpit natively and use `./scripts/bootstrap.sh`.

## 3. Scaffold the applications

- Create `apps/api` with Laravel 13.
- Create `apps/web` with React, Vite and TypeScript.
- Configure formatting, static analysis, tests and CI before feature work.
- Configure Laravel Sanctum for same-site browser sessions and API tokens for supported non-browser clients. Document any cross-site cookie setup explicitly.
- Generate frontend API types from `contracts/openapi.yaml`.

## 4. Deliver foundations before feature modules

The first mergeable vertical slice must include:
1. Health/readiness endpoints and deployment pipeline.
2. Authentication, email verification, MFA hooks and session security.
3. Organizations, personal workspaces, memberships, roles and permission policies.
4. Tenant-scoped data access with negative cross-tenant tests.
5. Audit log and notification foundation.
6. Design tokens, app shell, route guards and loading/error/empty states.

Do not start with AI video generation or broad social-network coverage. Those depend on identity, authorization, usage metering, storage, queues, connector contracts and reliable publishing.

## 5. First end-to-end product slice

`Create workspace → create brand → connect one approved test account → create draft → create destination variant → submit for approval → schedule → publish through sandbox/test account → reconcile status → record analytics with provenance.`

In parallel, build a read-only feed using fixture data and one real authorized source. Never present fixtures as live external data.

## 6. Growth-service gates to start in parallel

- Begin Google Business Profile API access application and written third-party policy consultation. Do not enable client automation until cleared.
- Register/review the WhatsApp Business Platform app, phone-number onboarding, webhook and template requirements. Build a consent/suppression ledger before messaging.
- Select the first website hosting/deployment provider and define whether v1 is static/block-based or server-rendered. Build an isolated preview pipeline.
- Use invited UGC creators first; approve contract/release templates and rights fields before distributing deliverables.
- Build social automation recipes on the existing workflow/policy engine; do not create a parallel scheduler.

## 7. Definition of kickoff complete

Engineering may begin feature epics when:
- repository layout and CI are agreed;
- PHP/Node/database/Redis versions are pinned;
- environment bootstrap works on a clean machine;
- lint, static analysis, unit and integration test commands are documented;
- auth, tenancy and permission patterns are demonstrated;
- OpenAPI generation is reproducible;
- staging and secret-management owners are identified;
- one social API app registration owner is assigned;
- acceptance criteria are attached to first sprint issues.

## 8. First sprint deliverables

| Deliverable | Required evidence |
|---|---|
| Repository and CI | clean build, checks and test report on pull request |
| API foundation | versioned health, auth and current-user endpoints |
| Web foundation | authenticated shell, routes and responsive layout |
| Tenant foundation | organization/workspace CRUD with policy tests |
| Design system | tokens, buttons, fields, dialogs, navigation and theme switch |
| Local development | new developer bootstraps without undocumented steps |
| Decision register | unresolved decisions assigned owner and milestone |

## 9. Work not to block the first sprint

Begin platform API approval processes immediately, but do not block foundations on approvals. Build adapters against fixtures and sandboxes. Actual platform publishing is enabled only after app review, scopes and account eligibility are verified.
