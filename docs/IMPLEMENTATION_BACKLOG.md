# Initial Implementation Backlog

This is the first engineering backlog. Convert each task into an issue with an owner, estimate, acceptance criteria and linked test plan. Keep stories independently mergeable; do not make one giant “build AutoCanvas” ticket.

## Epic E00 — Repository and developer experience

- [ ] E00-01 Create monorepo with `apps/api`, `apps/web`, `packages/api-client`, `contracts`, `docs`, `infrastructure`, `scripts`.
- [ ] E00-02 Add editorconfig, gitignore, formatting and lint commands.
- [ ] E00-03 Add CI for PHP, TypeScript, tests, OpenAPI lint and secret/dependency scans.
- [ ] E00-04 Add Docker Compose local dependencies and seed scripts.
- [ ] E00-05 Add contribution guide, PR template and issue templates.
- [ ] E00-06 Document clean-machine bootstrap and supported toolchain.

**Acceptance:** a new developer can clone, configure, boot dependencies, scaffold apps, run tests and submit a passing PR without undocumented steps.

## Epic E01 — API and frontend foundations

- [ ] E01-01 Scaffold Laravel 13 API with `/api/v1` route group.
- [ ] E01-02 Scaffold React + Vite + TypeScript app.
- [ ] E01-03 Implement health live/ready endpoints.
- [ ] E01-04 Add OpenAPI validation and generated client workflow.
- [ ] E01-05 Add standardized API envelope, validation and error mapping.
- [ ] E01-06 Add structured logging, correlation IDs and exception reporting.
- [ ] E01-07 Add responsive app shell, router, route guards and global error boundary.

## Epic E02 — Identity, organization and tenancy

- [ ] E02-01 Authentication, email verification, password reset and session management.
- [ ] E02-02 MFA enrollment/recovery and privileged-role enforcement.
- [ ] E02-03 Personal workspace creation.
- [ ] E02-04 Organizations, invitations and memberships.
- [ ] E02-05 Roles, permissions and policy middleware.
- [ ] E02-06 Tenant-scoped repositories/query scopes and resource policies.
- [ ] E02-07 Audit log for membership, role and security events.
- [ ] E02-08 Cross-tenant negative test suite.

**Acceptance:** no resource can be accessed solely by guessing/changing an ID; policy tests cover every resource type.

## Epic E03 — Design system and UX foundation

- [ ] E03-01 Implement design tokens, typography, spacing, elevations and semantic colors from `Design.md`.
- [ ] E03-02 Implement light/dark/system theme and accessible rounded toggle.
- [ ] E03-03 Build navigation, buttons, fields, select, menus, tabs, cards and data display.
- [ ] E03-04 Build dialog, drawer, toast, tooltip, command palette and global search shell.
- [ ] E03-05 Establish loading, skeleton, empty, error, forbidden and offline states.
- [ ] E03-06 Add keyboard and screen-reader tests to shared primitives.

## Epic E04 — Brand and asset foundation

- [ ] E04-01 Brand CRUD, localization and timezone.
- [ ] E04-02 Brand identity: colors, logo, fonts and voice.
- [ ] E04-03 Audience/persona, goals, industry, location and content pillars.
- [ ] E04-04 Products/services, verified claims and prohibited claims.
- [ ] E04-05 Private media library, upload validation, metadata and signed delivery.
- [ ] E04-06 Brand profile versioning and approval of extracted facts.

## Epic E05 — Social connection framework

- [ ] E05-01 Connector interface and provider/account models.
- [ ] E05-02 OAuth start/callback/disconnect with state and PKCE where supported.
- [ ] E05-03 Token encryption, refresh locks, expiry and revocation handling.
- [ ] E05-04 Per-account capability registry and UI/API enforcement.
- [ ] E05-05 Connector fixture suite and contract harness.
- [ ] E05-06 Select first real connector based on app-review readiness.
- [ ] E05-07 Add network integration status and reauthorization UX.

## Epic E06 — Content and publishing

- [ ] E06-01 Content model, drafts, status transitions and version history.
- [ ] E06-02 Platform destination variants and preview validation.
- [ ] E06-03 Media attachment and transformation pipeline.
- [ ] E06-04 Content calendar with timezone-aware scheduling.
- [ ] E06-05 Approval assignments, comments and material-change invalidation.
- [ ] E06-06 Scheduled job/outbox and idempotency keys.
- [ ] E06-07 Publish worker, callback/webhook handling and reconciliation.
- [ ] E06-08 Failure states, retries, manual retry and duplicate prevention.

## Epic E07 — Unified feed and discovery

- [ ] E07-01 Normalized feed item schema and source provenance.
- [ ] E07-02 Feed ingestion jobs, cursor checkpoints and deduplication.
- [ ] E07-03 Feed filters and saved collections.
- [ ] E07-04 Ranking signals, personalization settings and reset controls.
- [ ] E07-05 Source/creator/topic search and permitted public discovery adapters.
- [ ] E07-06 “Why am I seeing this?” explanation endpoint and UX.
- [ ] E07-07 Source freshness and unsupported-source UX.

## Epic E08 — AI provider gateway and studio

- [ ] E08-01 AI provider/task capability contracts.
- [ ] E08-02 OpenAI, Anthropic and Gemini text adapters.
- [ ] E08-03 BYOK secret CRUD/test/rotate/delete.
- [ ] E08-04 Managed billing estimates, reservations and ledger reconciliation.
- [ ] E08-05 Brand context assembler and prompt/template versioning.
- [ ] E08-06 Research/idea/strategy/copy/translation generation.
- [ ] E08-07 Platform adaptation and structured content validation.
- [ ] E08-08 Image/video/voice adapter contracts and asynchronous job lifecycle.
- [ ] E08-09 Evaluation and moderation suite.

## Epic E09 — Collaboration and inbox

- [ ] E09-01 Team role templates and client workspace access.
- [ ] E09-02 Draft comments, mentions and task assignments.
- [ ] E09-03 Unified notification preferences and delivery.
- [ ] E09-04 Inbox conversation schema and source capability map.
- [ ] E09-05 Assignment, status, response drafts and send approval.

## Epic E10 — Analytics

- [ ] E10-01 Metric dictionary with source and freshness.
- [ ] E10-02 Analytics ingestion adapters and checkpoints.
- [ ] E10-03 Cross-platform dashboards and date/timezone controls.
- [ ] E10-04 Content performance comparisons.
- [ ] E10-05 Exportable reports and access checks.
- [ ] E10-06 Evidence-grounded AI insights.

## Epic E11 — Automation and autonomy

- [ ] E11-01 Workflow schema, version and validation.
- [ ] E11-02 Trigger/condition/action registry.
- [ ] E11-03 Run/step state machine, leases and idempotency.
- [ ] E11-04 Assistant/Copilot/Autopilot policy evaluator.
- [ ] E11-05 Approval, budget/frequency caps, quiet hours and allowlists.
- [ ] E11-06 Dry run, run history, audit evidence and emergency stop.
- [ ] E11-07 Prompt injection and unsafe tool-use evaluations.

## Epic E12 — Billing, agencies and SaaS operations

- [ ] E12-01 Plan and entitlement service.
- [ ] E12-02 Usage ledger and credit reservation.
- [ ] E12-03 Payment adapter and verified webhook processing.
- [ ] E12-04 Subscription lifecycle, invoices, tax and cancellation.
- [ ] E12-05 Agency/client hierarchy and limits.
- [ ] E12-06 White-label configuration and domain validation.

## First sprint recommendation

Select tasks E00-01 through E00-04, E01-01 through E01-05, E02-01 through E02-06 (minimum viable auth/tenant path) and E03-01 through E03-03. Keep the first sprint narrow enough to prove a complete vertical slice, and do not start provider-specific publishing until connector contract and tenant permissions exist.

## Epic E13 — Google Business Profile & Reviews

- [ ] E13-01 Complete Google API access application and obtain written review of third-party SaaS policy path.
- [ ] E13-02 Build GBP connector contract, fixture adapter and policy/capability gate.
- [ ] E13-03 Implement account/location discovery and verified-location state where authorized.
- [ ] E13-04 Implement profile snapshot/change request workflow with consent and provider-state reconciliation.
- [ ] E13-05 Implement posts/media capabilities only after policy and endpoint validation.
- [ ] E13-06 Implement Reviews API `v1alpha` adapter: list/get/search/summary/reply/delete reply.
- [ ] E13-07 Implement review inbox, AI reply draft, approval, express consent and moderation-state sync.
- [ ] E13-08 Enforce provider content TTL, attribution, disassociation and audit requirements.

**Acceptance:** No API call is possible while the Google policy gate is unresolved; verified-location and explicit-consent rules pass; review reply states are reconciled.

## Epic E14 — WhatsApp Business Automation

- [ ] E14-01 WABA/phone onboarding, capability registry and encrypted credentials.
- [ ] E14-02 Webhook endpoint with signature verification, replay defense and event dedupe.
- [ ] E14-03 Contact, conversation, message and consent/suppression models.
- [ ] E14-04 Template manager with category, locale, approval and version state.
- [ ] E14-05 Shared inbox, assignment, internal notes and human handoff.
- [ ] E14-06 Flow builder and execution state machine.
- [ ] E14-07 Campaign preview with opt-in eligibility, opt-out, caps, provider charge and quality checks.
- [ ] E14-08 Delivery/quality analytics and message cost reconciliation.

**Acceptance:** A user cannot send when consent/template/permission/quality/limit/policy conditions fail; inbound events are replay-safe.

## Epic E15 — Website Studio & Development

- [ ] E15-01 Website project, brief and sitemap domain.
- [ ] E15-02 Theme, reusable sections and constrained responsive block editor.
- [ ] E15-03 Page/CMS revision and approval workflow.
- [ ] E15-04 Media library integration and rights metadata.
- [ ] E15-05 SEO inspector, redirects, sitemap and structured data validation.
- [ ] E15-06 Forms builder, spam defense, consent and submission inbox.
- [ ] E15-07 Hosting/deployment adapter, isolated preview build and immutable releases.
- [ ] E15-08 Custom domain verification, SSL status, publish/rollback and health monitoring.
- [ ] E15-09 Agency client brief, milestones, approvals and maintenance plans.

**Acceptance:** A site can be planned, edited, previewed, approved, deployed and rolled back without cross-tenant access or shared-process code execution.

## Epic E16 — UGC Content Creation & Creator Operations

- [ ] E16-01 Creator directory and invited creator access.
- [ ] E16-02 UGC campaign brief, budget, deliverables and milestones.
- [ ] E16-03 Agreements, talent releases and rights-grant data model.
- [ ] E16-04 AI brief/script/shot-list generation and claim checks.
- [ ] E16-05 Secure deliverable uploads, review comments, revisions and approvals.
- [ ] E16-06 Rights-aware asset library/distribution gates and expiry alerts.
- [ ] E16-07 Payment milestone tracking; defer escrow/marketplace payouts until legal/payment gate.
- [ ] E16-08 Synthetic content classification and required disclosure workflow.

**Acceptance:** Distribution is blocked if rights do not cover the requested channel, territory, duration, paid usage or derivative.

## Epic E17 — Social Media Automation Recipes

- [ ] E17-01 Social trigger/action catalogue on shared workflow engine.
- [ ] E17-02 Prebuilt recipes for content scheduling, repurposing, social listening and reporting.
- [ ] E17-03 Comment/mention triage and AI reply drafting.
- [ ] E17-04 Capability/permission/consent check at every external action.
- [ ] E17-05 Frequency caps, duplicate/cooldown rules, quiet hours and kill switch.
- [ ] E17-06 Dry-run preview, run history, audit and policy-denial explanations.

**Acceptance:** No unsupported, spammy or unconsented action is executed; idempotency and emergency stop tests pass.

## Epic E18 — Cross-service growth orchestration

- [ ] E18-01 Unified brand service map: social accounts, Google locations, WhatsApp numbers, websites and UGC campaigns.
- [ ] E18-02 Cross-service campaign planning and shared asset/rights references.
- [ ] E18-03 Unified activity/audit center and notifications.
- [ ] E18-04 Cross-service metrics with source definitions and no false metric equivalence.
- [ ] E18-05 Shared entitlements and provider-cost pass-through ledger.

**Acceptance:** A single brand workspace can coordinate services without bypassing each module's tenancy, permissions, consent or external provider gates.
