# Product & Engineering Roadmap

This roadmap is a sequencing proposal for a complete product delivered in controlled, production-grade phases. “Complete platform” is the target product scope; it does not mean shipping every integration before learning from real users or bypassing third-party review.

## Phase 0 — Engineering foundation

**Outcome:** reproducible development, secure tenancy and a deployed skeleton.

- Monorepo, CI, local Compose, lint/type/static analysis/test commands.
- Laravel API, React shell, design tokens, routing and responsive app shell.
- Authentication, MFA hooks, organizations, personal workspaces, memberships, RBAC and audit log.
- Tenant scoping, file storage abstraction, queue/notification foundation.
- OpenAPI validation and generated TypeScript API client.
- Observability, secrets, staging and first backup/restore drill.

**Exit:** clean bootstrap, protected routes, tenant-isolation suite and deployment to staging.

## Phase 1 — Brands, social connections and content core

**Outcome:** users can manage identity and content without depending on broad external access.

- Brand profiles, assets, voice, audience, locales, content pillars and campaigns.
- Social account connection framework, OAuth state/PKCE, encrypted credentials and capability registry.
- One initial production connector selected based on approval readiness; all other connectors use adapter contracts and fixtures.
- Content objects, drafts, versions, destination variants, media library and asset processing.
- Content calendar, manual schedule and approval flow.
- Publish orchestration, idempotency, retries and reconciliation.

**Exit:** one account can complete draft → review → approve → schedule → publish → reconcile in staging/approved production test.

## Phase 2 — Unified feed and discovery

**Outcome:** a reliable feed from connected accounts and authorized discovery sources.

- Normalized feed item model, source provenance, deduplication and freshness.
- Feed ranking, personalization controls and explicit filters.
- Saved items/collections and optional “Why am I seeing this?” explanation.
- Source connectors, licensed/public research sources and rate-limit-aware ingestion.
- Search, topic, creator, keyword and competitor discovery within permitted access.

**Exit:** users can trace each item to source, timestamp, collection and authorized retrieval path.

## Phase 3 — AI studio and provider gateway

**Outcome:** brand-aware, auditable creation with managed AI and BYOK.

- Provider registry and capability routing for text/research first.
- Brand context and profile versioning; user approval of extracted facts.
- Idea, strategy, copy, platform adaptation, translation and reply assistance.
- Media generation adapter interfaces; add image/video/voice providers according to commercial approval.
- Usage reservation, reconciliation, credit ledger and budgets.
- Evaluation suites and human review.

**Exit:** no AI job runs without billing route, policy checks, brand context and traceable output provenance.

## Phase 4 — Inbox, analytics and collaboration

**Outcome:** day-to-day management in one workspace.

- Unified inbox for supported channels and interaction types.
- Assignment, internal comments, approval and team notifications.
- Performance ingestion, normalized metrics, dashboards and report export.
- AI performance insights with evidence and caveats.

**Exit:** source freshness, attribution and API coverage are visible for every metric.

## Phase 5 — Automation and configurable autonomy

**Outcome:** bounded workflows that safely execute repetitive operations.

- Trigger/condition/action workflow builder.
- Assistant, Copilot and Autopilot scopes; budgets, limits, quiet hours and allowlists.
- Policy engine, approval gates, step ledger, kill switch and run history.
- Simulation/dry run and policy explainability.

**Exit:** hard-stop tests pass; automation cannot self-escalate permissions or budget.

## Phase 6 — Commercial platform and global readiness

**Outcome:** a sellable SaaS platform with agencies, enterprise and white-label capability.

- Plans, subscriptions, entitlements, payment adapters, invoice/tax integrations.
- Agency/client isolation, advanced roles, SSO options and enterprise audit/export.
- White-label brand/domain and reseller administration.
- Localization, market-specific legal checks, support operations and billing localization.

**Exit:** paid lifecycle, cancellation, refunds/chargebacks, account deletion and support runbooks tested.

## Parallel workstreams

- Social network developer app registrations and app reviews begin in Phase 0.
- Brand design system, accessibility and localization run throughout.
- Threat modeling and privacy review precede each new connector, inbox data type and AI capability.
- Developer documentation, customer help and support training evolve with each phase.

## Prioritization rule

Prioritize by user value × frequency × confidence, adjusted for risk, dependency and API readiness. Do not prioritize a visually impressive AI media feature ahead of tenant isolation, asset rights, queue reliability, billing controls or publishing reconciliation.

## Phase 7 — Growth services portfolio

**Outcome:** AutoCanvas manages a brand's owned web presence, local reputation, customer messaging and creator content alongside social operations.

- **Google Business Profile & Reviews:** start access application and policy consultation in parallel with foundation work; ship fixture-backed UX and capability registry; enable live operations only when Google access and third-party SaaS path are confirmed. Reviews `v1alpha` is isolated and monitored for change.
- **WhatsApp Business Automation:** WABA onboarding, consent ledger, templates, webhook inbox and human handoff before campaign/flow autopilot.
- **Website Studio:** brief/sitemap, page blocks, CMS, preview and SEO; then isolated build/deploy provider, custom domains, forms, analytics and maintenance.
- **UGC Studio:** invited creators, brief, script, submissions, reviews and rights enforcement first; marketplace/payouts later after compliance.
- **Social Automation:** prebuilt safe recipes, listening/triage, reply drafting and bounded execution on the existing connector framework.

**Exit:** each service has production capability evidence, per-tenant permissions, external side-effect idempotency, consent/rights checks, telemetry, customer support content and a rollback/disable path.

## Growth-service sequencing constraints

1. Do not let Google Business Profile integration block other work; its third-party API policy approval is an external release gate.
2. WhatsApp consent, opt-out, templates, and webhook reliability precede AI Autopilot messaging.
3. Website Studio launches with a constrained block builder and isolated builds before allowing custom code.
4. UGC starts with invited creators and explicit licenses before a public marketplace or escrow.
5. Social automation reuses the existing workflow engine; do not create a second scheduler or a second permissions system.
