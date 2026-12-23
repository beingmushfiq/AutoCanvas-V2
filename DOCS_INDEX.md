# AutoCanvas Documentation Index

## Start and product design
- [`START_HERE.md`](START_HERE.md) — immediate development kickoff.
- [`Design.md`](Design.md) — UX, visual system, navigation, screen states and interactions.
- [`reference/AutoCanvas_Master_PRD_v1.1.docx`](reference/AutoCanvas_Master_PRD_v1.1.docx) — founder-approved product baseline.
- [`docs/USER_FLOWS.md`](docs/USER_FLOWS.md) — key end-to-end journeys and state transitions.

## Engineering
- [`docs/ARCHITECTURE.md`](docs/ARCHITECTURE.md) — application architecture and boundaries.
- [`docs/PROJECT_STRUCTURE.md`](docs/PROJECT_STRUCTURE.md) — monorepo structure and domain organization.
- [`docs/DATA_MODEL.md`](docs/DATA_MODEL.md) — entities, relationships and tenancy.
- [`docs/API_CONTRACT.md`](docs/API_CONTRACT.md) — API conventions.
- [`contracts/openapi.yaml`](contracts/openapi.yaml) — OpenAPI 3.1 contract including the expanded growth-service endpoint families.
- [`docs/WEBHOOKS_AND_EVENTS.md`](docs/WEBHOOKS_AND_EVENTS.md) — asynchronous events and webhook processing.

## Product systems
- [`docs/INTEGRATIONS.md`](docs/INTEGRATIONS.md) — social connectors and capability model.
- [`docs/AI_SYSTEM.md`](docs/AI_SYSTEM.md) — provider gateway, managed AI and BYOK.
- [`docs/AUTOMATION.md`](docs/AUTOMATION.md) — Assistant/Copilot/Autopilot policy.
- [`docs/BILLING.md`](docs/BILLING.md) — plans, entitlements and usage ledger.

## Quality, security and operations
- [`docs/SECURITY.md`](docs/SECURITY.md) — security and privacy controls.
- [`docs/TESTING.md`](docs/TESTING.md) — test layers and acceptance journeys.
- [`docs/ACCESSIBILITY_I18N.md`](docs/ACCESSIBILITY_I18N.md) — WCAG, languages, time zones and localization.
- [`docs/LEGAL_COMPLIANCE.md`](docs/LEGAL_COMPLIANCE.md) — legal/platform policy workstream.
- [`docs/DATA_GOVERNANCE.md`](docs/DATA_GOVERNANCE.md) — data categories, retention and privacy workflows.
- [`docs/OBSERVABILITY.md`](docs/OBSERVABILITY.md) — metrics, SLOs and incident process.
- [`docs/DEPLOYMENT.md`](docs/DEPLOYMENT.md) — environments, release and rollback.
- [`docs/RELEASE_CHECKLIST.md`](docs/RELEASE_CHECKLIST.md) — production release gate.
- [`docs/RISK_REGISTER.md`](docs/RISK_REGISTER.md) — initial product and engineering risk log.
- [`docs/runbooks/`](docs/runbooks/) — operational recovery procedures.

## Delivery governance
- [`docs/ROADMAP.md`](docs/ROADMAP.md) — phased roadmap.
- [`docs/IMPLEMENTATION_BACKLOG.md`](docs/IMPLEMENTATION_BACKLOG.md) — starter epics and tasks.
- [`docs/DEFINITION_OF_DONE.md`](docs/DEFINITION_OF_DONE.md) — completion criteria.
- [`docs/DECISIONS.md`](docs/DECISIONS.md) — accepted and deferred product/technical decisions.
- [`docs/adr/`](docs/adr/) — architecture decision records.
- [`docs/CONTRIBUTING.md`](docs/CONTRIBUTING.md) — developer workflow.

## Local setup
- [`scripts/bootstrap.ps1`](scripts/bootstrap.ps1) / [`scripts/local-db.sql`](scripts/local-db.sql) — local setup on Laragon (MySQL, Redis, Mailpit); no Docker.
- [`.env.example`](.env.example) — configuration key inventory; contains no production secrets.
- [`.editorconfig`](.editorconfig) and [`.gitignore`](.gitignore) — repository defaults.


## Growth services
- [`docs/SERVICE_INTEGRATION_MATRIX.md`](docs/SERVICE_INTEGRATION_MATRIX.md) — service domains, integration dependencies and delivery gates.
- [`docs/LOCAL_PRESENCE_AND_REPUTATION.md`](docs/LOCAL_PRESENCE_AND_REPUTATION.md) — Google Business Profile and Google Review management.
- [`docs/WHATSAPP_AUTOMATION.md`](docs/WHATSAPP_AUTOMATION.md) — WhatsApp Business Platform, shared inbox, consent, templates and automation.
- [`docs/WEBSITE_STUDIO.md`](docs/WEBSITE_STUDIO.md) — website projects, page builder/CMS, SEO, forms, domains and deployments.
- [`docs/UGC_CREATION.md`](docs/UGC_CREATION.md) — creator campaigns, content production, rights and distribution.
- [`docs/SOCIAL_MEDIA_AUTOMATION.md`](docs/SOCIAL_MEDIA_AUTOMATION.md) — platform-aware automation recipes and safeguards.
