# Implementation Backlog

This is the engineering backlog. Convert each task into an issue with an owner, estimate, acceptance criteria and linked test plan. Keep stories independently mergeable; do not make one giant “build AutoCanvas” ticket.

## Progress (updated 20 Dec 2026, after Stage 11e)

`[x]` = done. Unticked items marked *Partly done* have working parts; the note says what's missing. Stage mapping and details are in [`DEVELOPMENT_PLAN.md`](DEVELOPMENT_PLAN.md); decision IDs (D-…) refer to [`DECISIONS.md`](DECISIONS.md).

| Epic | Stage | Done | Partly done | Open |
|---|---|---|---|---|
| E00 Repository and developer experience | 0 | 6 | 0 | 0 |
| E01 API and frontend foundations | 1 | 6 | 1 | 0 |
| E02 Identity, organization and tenancy | 2 | 8 | 0 | 0 |
| E03 Design system and UX foundation | 1 | 5 | 1 | 0 |
| E04 Brand and asset foundation | 3 | 4 | 2 | 0 |
| E05 Social connection framework | 4 | 5 | 1 | 1 |
| E06 Content and publishing | 5 | 6 | 2 | 0 |
| E07 Unified feed and discovery | 6 | 5 | 2 | 0 |
| E08 AI provider gateway and studio | 7 | 5 | 3 | 1 |
| E12 Billing, agencies and SaaS operations | 7, 10 | 6 | 0 | 0 |
| E09 Collaboration and inbox | 8 | 2 | 3 | 0 |
| E10 Analytics | 8 | 4 | 1 | 1 |
| E11 Automation and autonomy | 9 | 7 | 0 | 0 |
| E17 Social automation recipes | 9 | 5 | 1 | 0 |
| E16 UGC content creation | 11a | 7 | 1 | 0 |
| E14 WhatsApp Business automation | 11b | 6 | 2 | 0 |
| E15 Website Studio & Development | 11c | 8 | 1 | 0 |
| E13 Google Business Profile & Reviews | 11d (fixture-only) | 2 | 4 | 2 |
| E18 Cross-service growth orchestration | 11e | 4 | 1 | 0 |

**Carry-over work** (the partly done items, grouped): external exception reporting and Playwright end-to-end tests; brand colours, fonts and location; a reusable connector contract harness; reviewer assignment and comment threads (Stage 8); provider webhooks (first real connector); the saved-view picker in the Social Hub; public discovery providers; AI research/strategy tasks, media generation, evaluation sets and low-balance alerts; client workspaces, tasks, contributor reply approval and AI analytics insights; scheduling and repurposing recipes, webhook triggers and branching in automations; other payment gateways, per-country tax, refunds and branded sign-in per domain.

## Epic E00 — Repository and developer experience

- [x] E00-01 Create monorepo with `apps/api`, `apps/web`, `packages/api-client`, `contracts`, `docs`, `infrastructure`, `scripts`. — *Done: Stage 0 (D-022).*
- [x] E00-02 Add editorconfig, gitignore, formatting and lint commands. — *Done: `.editorconfig`, Pint, oxlint, Prettier.*
- [x] E00-03 Add CI for PHP, TypeScript, tests, OpenAPI lint and secret/dependency scans. — *Done: GitHub Actions: tests on MySQL/Redis, contract lint, client drift, gitleaks (D-029).*
- [x] E00-04 Add Docker Compose local dependencies and seed scripts. — *Done: compose with MySQL, Redis, Mailpit, SeaweedFS; demo seeder.*
- [x] E00-05 Add contribution guide, PR template and issue templates. — *Done: CONTRIBUTING.md, PR and issue templates.*
- [x] E00-06 Document clean-machine bootstrap and supported toolchain. — *Done: `scripts/bootstrap.*`, README, HANDOFF.md.*

**Acceptance:** a new developer can clone, configure, boot dependencies, scaffold apps, run tests and submit a passing PR without undocumented steps.

## Epic E01 — API and frontend foundations

- [x] E01-01 Scaffold Laravel 13 API with `/api/v1` route group. — *Done: Stage 1.*
- [x] E01-02 Scaffold React + Vite + TypeScript app. — *Done: React 19, Vite 8, TypeScript 7.*
- [x] E01-03 Implement health live/ready endpoints. — *Done: database, cache, storage checks.*
- [x] E01-04 Add OpenAPI validation and generated client workflow. — *Done: Spectral + `openapi-typescript`; drift check in CI.*
- [x] E01-05 Add standardized API envelope, validation and error mapping. — *Done: one envelope for every failure (D-034).*
- [x] E01-06 Add structured logging, correlation IDs and exception reporting. — *Done: structured logs and request IDs (D-033); external error reporter on the Sentry protocol, dormant until a DSN is set (D-171).*
- [x] E01-07 Add responsive app shell, router, route guards and global error boundary. — *Done: React Router data router, auth/workspace guards, error boundary.*

## Epic E02 — Identity, organization and tenancy

- [x] E02-01 Authentication, email verification, password reset and session management. — *Done: Sanctum + Fortify, no enumeration, session list (D-038 – D-040, D-045).*
- [x] E02-02 MFA enrollment/recovery and privileged-role enforcement. — *Done: TOTP + recovery codes, required for org owners/admins (D-043).*
- [x] E02-03 Personal workspace creation. — *Done: Stage 2.*
- [x] E02-04 Organizations, invitations and memberships. — *Done: hashed invitation tokens; verified email required (D-044).*
- [x] E02-05 Roles, permissions and policy middleware. — *Done: 5 roles × 17 permissions (D-042).*
- [x] E02-06 Tenant-scoped repositories/query scopes and resource policies. — *Done: membership-resolved workspace, scoped bindings, 404 for non-members (D-041).*
- [x] E02-07 Audit log for membership, role and security events. — *Done: append-only, HMAC IPs (D-046).*
- [x] E02-08 Cross-tenant negative test suite. — *Done: `CrossTenantIsolationTest`, extended every stage.*

**Acceptance:** no resource can be accessed solely by guessing/changing an ID; policy tests cover every resource type.

## Epic E03 — Design system and UX foundation

- [x] E03-01 Implement design tokens, typography, spacing, elevations and semantic colors from `Design.md`. — *Done: Tailwind v4 tokens from Design.md.*
- [x] E03-02 Implement light/dark/system theme and accessible rounded toggle. — *Done: applied before paint (D-037).*
- [x] E03-03 Build navigation, buttons, fields, select, menus, tabs, cards and data display. — *Done: Stage 1 primitives.*
- [x] E03-04 Build dialog, drawer, toast, tooltip, command palette and global search shell. — *Done: command palette and search shell.*
- [x] E03-05 Establish loading, skeleton, empty, error, forbidden and offline states. — *Done: Stage 1.*
- [x] E03-06 Add keyboard and screen-reader tests to shared primitives. — *Done: axe checks on every screen plus keyboard/screen-reader tests for Menu, Select, Tooltip and Toast (D-177); Playwright journeys cover the critical flows (D-172).*

## Epic E04 — Brand and asset foundation

- [x] E04-01 Brand CRUD, localization and timezone. — *Done: locale and time zone per brand.*
- [ ] E04-02 Brand identity: colors, logo, fonts and voice. — *Partly done: logo and voice done; colours and fonts not modelled yet.*
- [ ] E04-03 Audience/persona, goals, industry, location and content pillars. — *Partly done: audiences, goals, category and pillars done; location not modelled.*
- [x] E04-04 Products/services, verified claims and prohibited claims. — *Done: products, claims with provenance, rules (D-053).*
- [x] E04-05 Private media library, upload validation, metadata and signed delivery. — *Done: presigned uploads, byte checks, signed URLs (D-050, D-051); EXIF kept in library originals (D-056).*
- [x] E04-06 Brand profile versioning and approval of extracted facts. — *Done: immutable versions; unconfirmed facts block approval (D-052, D-053).*

## Epic E05 — Social connection framework

- [x] E05-01 Connector interface and provider/account models. — *Done: `ProviderConnector`, `ConnectorRegistry` (D-057).*
- [x] E05-02 OAuth start/callback/disconnect with state and PKCE where supported. — *Done: single-use hashed state + PKCE S256 (D-059).*
- [x] E05-03 Token encryption, refresh locks, expiry and revocation handling. — *Done: SecretVault AES-256-GCM, refresh under lock (D-060, D-062); production KMS pending.*
- [x] E05-04 Per-account capability registry and UI/API enforcement. — *Done: `CapabilityGuard` before every external action (D-061).*
- [ ] E05-05 Connector fixture suite and contract harness. — *Partly done: Test Network scenarios and failure markers; no generic contract harness for future connectors yet.*
- [ ] E05-06 Select first real connector based on app-review readiness. — *Open: waiting on app review (X-003).*
- [x] E05-07 Add network integration status and reauthorization UX. — *Done: Settings → Connections, reconnect flow.*

## Epic E06 — Content and publishing

- [x] E06-01 Content model, drafts, status transitions and version history. — *Done: immutable versions with conflict detection (D-064).*
- [x] E06-02 Platform destination variants and preview validation. — *Done: per-account text, previews and validation (D-070).*
- [x] E06-03 Media attachment and transformation pipeline. — *Done: re-encoded `publish` rendition strips EXIF (D-069).*
- [x] E06-04 Content calendar with timezone-aware scheduling. — *Done: month/week/list; IANA time zones.*
- [ ] E06-05 Approval assignments, comments and material-change invalidation. — *Partly done: approval bound to a version, request-changes comments, edits invalidate (D-065); reviewer assignment and threads in Stage 8.*
- [x] E06-06 Scheduled job/outbox and idempotency keys. — *Done: destinations table as outbox, stable idempotency keys (D-066, D-067).*
- [ ] E06-07 Publish worker, callback/webhook handling and reconciliation. — *Partly done: publish worker and reconciliation done; provider webhooks wait for a real connector.*
- [x] E06-08 Failure states, retries, manual retry and duplicate prevention. — *Done: backoff, manual retry, check-before-retry for unknown outcomes (D-067).*

## Epic E07 — Unified feed and discovery

- [x] E07-01 Normalized feed item schema and source provenance. — *Done: provenance and authorization basis on every item (D-073, D-074).*
- [x] E07-02 Feed ingestion jobs, cursor checkpoints and deduplication. — *Done: conditional requests, cursors, URL dedupe, backoff (D-078).*
- [ ] E07-03 Feed filters and saved collections. — *Partly done: filters, team saves and saved-views API done; saved-view picker not in the UI yet.*
- [x] E07-04 Ranking signals, personalization settings and reset controls. — *Done: ranking v1, followed topics, feedback, reset (D-076, D-077).*
- [ ] E07-05 Source/creator/topic search and permitted public discovery adapters. — *Partly done: search across collected posts and Discover topics; public discovery adapters need a licensed/approved provider.*
- [x] E07-06 “Why am I seeing this?” explanation endpoint and UX. — *Done: explanation endpoint and dialog (D-076).*
- [x] E07-07 Source freshness and unsupported-source UX. — *Done: freshness states and plain-language errors.*

## Epic E08 — AI provider gateway and studio

- [x] E08-01 AI provider/task capability contracts. — *Done: `AiTextProvider` contract and provider catalog (D-081).*
- [x] E08-02 OpenAI, Anthropic and Gemini text adapters. — *Done: Anthropic via official SDK; OpenAI and Gemini over HTTPS; untested live until keys are set (D-081).*
- [x] E08-03 BYOK secret CRUD/test/rotate/delete. — *Done: encrypted, tested on save, rotate/delete, audited (D-090).*
- [x] E08-04 Managed billing estimates, reservations and ledger reconciliation. — *Done: reserve → run → settle on an append-only ledger (D-085, D-086).*
- [x] E08-05 Brand context assembler and prompt/template versioning. — *Done: approved-profile grounding and versioned templates (D-087).*
- [ ] E08-06 Research/idea/strategy/copy/translation generation. — *Partly done: ideas, copy and rewrite done; research, strategy and translation not yet.*
- [ ] E08-07 Platform adaptation and structured content validation. — *Partly done: destination length fitting and output checks done (D-089); per-network variants not yet.*
- [ ] E08-08 Image/video/voice adapter contracts and asynchronous job lifecycle. — *Open: not started (D-091).*
- [ ] E08-09 Evaluation and moderation suite. — *Partly done: prompt-injection and grounding tests; no evaluation sets or moderation yet (D-091).*

## Epic E09 — Collaboration and inbox

- [ ] E09-01 Team role templates and client workspace access. — *Partly done: five system roles exist (D-042); client workspace access and custom templates in Stage 10.*
- [ ] E09-02 Draft comments, mentions and task assignments. — *Partly done: comments, mentions and reviewer assignment done (D-093, D-094); general tasks not yet.*
- [x] E09-03 Unified notification preferences and delivery. — *Done: per-type in-app and email preferences (D-095).*
- [x] E09-04 Inbox conversation schema and source capability map. — *Done: conversations, messages, checkpoints, capability-aware sources (D-096).*
- [ ] E09-05 Assignment, status, response drafts and send approval. — *Partly done: assignment, status, drafts, AI suggestions and guarded sending done (D-097); draft-then-approve for contributors not yet (D-098).*

## Epic E10 — Analytics

- [x] E10-01 Metric dictionary with source and freshness. — *Done: MetricCatalog with source, freshness and comparability (D-099).*
- [x] E10-02 Analytics ingestion adapters and checkpoints. — *Done: hourly pulls with checkpoints, revisions re-read (D-100).*
- [ ] E10-03 Cross-platform dashboards and date/timezone controls. — *Partly done: per-account dashboards with period and UTC labelling (D-101); cross-network comparison only for AutoCanvas-counted metrics by design.*
- [x] E10-04 Content performance comparisons. — *Done: post performance table with lifetime network metrics.*
- [x] E10-05 Exportable reports and access checks. — *Done: audited, permission-checked CSV with provenance (D-102).*
- [ ] E10-06 Evidence-grounded AI insights. — *Open: not started (D-103).*

## Epic E11 — Automation and autonomy

- [x] E11-01 Workflow schema, version and validation. — *Done: Stage 9 (D-105).*
- [x] E11-02 Trigger/condition/action registry. — *Done: code catalog (D-105, D-106).*
- [x] E11-03 Run/step state machine, leases and idempotency. — *Done (D-107).*
- [x] E11-04 Assistant/Copilot/Autopilot policy evaluator. — *Done (D-108, D-109).*
- [x] E11-05 Approval, budget/frequency caps, quiet hours and allowlists. — *Done (D-110, D-111).*
- [x] E11-06 Dry run, run history, audit evidence and emergency stop. — *Done (D-112, D-113).*
- [x] E11-07 Prompt injection and unsafe tool-use evaluations. — *Done as tests (D-114); a formal evaluation set is still open (D-116).*

## Epic E12 — Billing, agencies and SaaS operations

- [x] E12-01 Plan and entitlement service. — *Done: Stage 10 (D-117, D-118).*
- [x] E12-02 Usage ledger and credit reservation. — *Done: ledger and reservations (D-085), plan allowances and purchased credits (D-119).*
- [x] E12-03 Payment adapter and verified webhook processing. — *Done: Stripe and simulated gateways (D-120, D-121).*
- [x] E12-04 Subscription lifecycle, invoices, tax and cancellation. — *Done (D-122, D-123); tax handled by Stripe Tax when enabled, per-country setup open (D-127).*
- [x] E12-05 Agency/client hierarchy and limits. — *Done (D-124).*
- [x] E12-06 White-label configuration and domain validation. — *Done (D-125); serving on the domain is a deployment step.*

## First sprint recommendation

Select tasks E00-01 through E00-04, E01-01 through E01-05, E02-01 through E02-06 (minimum viable auth/tenant path) and E03-01 through E03-03. Keep the first sprint narrow enough to prove a complete vertical slice, and do not start provider-specific publishing until connector contract and tenant permissions exist.

## Epic E13 — Google Business Profile & Reviews

- [ ] E13-01 Complete Google API access application and obtain written review of third-party SaaS policy path.
- [x] E13-02 Build GBP connector contract, fixture adapter and policy/capability gate. — *Done: Stage 11d (D-158).*
- [ ] E13-03 Implement account/location discovery and verified-location state where authorized. — *Partly done on fixture data (D-159, D-160); Google adapter waits for E13-01.*
- [ ] E13-04 Implement profile snapshot/change request workflow with consent and provider-state reconciliation. — *Partly done on fixture data (D-161).*
- [ ] E13-05 Implement posts/media capabilities only after policy and endpoint validation.
- [ ] E13-06 Implement Reviews API `v1alpha` adapter: list/get/search/summary/reply/delete reply. — *Partly done: the adapter interface and fixture; the v1alpha adapter waits for E13-01.*
- [ ] E13-07 Implement review inbox, AI reply draft, approval, express consent and moderation-state sync. — *Partly done on fixture data (D-162); assignment open (D-163).*
- [x] E13-08 Enforce provider content TTL, attribution, disassociation and audit requirements. — *Done (D-159, D-160).*

**Acceptance:** No API call is possible while the Google policy gate is unresolved; verified-location and explicit-consent rules pass; review reply states are reconciled.

## Epic E14 — WhatsApp Business Automation

- [ ] E14-01 WABA/phone onboarding, capability registry and encrypted credentials. — *Partly done: Graph-checked connection with encrypted tokens (D-138); Embedded Signup open.*
- [x] E14-02 Webhook endpoint with signature verification, replay defense and event dedupe. — *Done (D-139).*
- [x] E14-03 Contact, conversation, message and consent/suppression models. — *Done (D-140, D-141).*
- [x] E14-04 Template manager with category, locale, approval and version state. — *Done (D-143).*
- [ ] E14-05 Shared inbox, assignment, internal notes and human handoff. — *Partly done: inbox, assignment, takeover and hand-off (D-144); internal notes open.*
- [x] E14-06 Flow builder and execution state machine. — *Done for keyword flows (D-144).*
- [x] E14-07 Campaign preview with opt-in eligibility, opt-out, caps, provider charge and quality checks. — *Done (D-142, D-145); pricing estimates open (D-147).*
- [x] E14-08 Delivery/quality analytics and message cost reconciliation. — *Done: statuses, categories and quality (D-146).*

**Acceptance:** A user cannot send when consent/template/permission/quality/limit/policy conditions fail; inbound events are replay-safe.

## Epic E15 — Website Studio & Development

- [x] E15-01 Website project, brief and sitemap domain. — *Done: Stage 11c, with the AI site planner (D-150, D-155).*
- [x] E15-02 Theme, reusable sections and constrained responsive block editor. — *Done: seven block types and checked theme tokens (D-149); reusable components open (D-157).*
- [x] E15-03 Page/CMS revision and approval workflow. — *Done (D-150).*
- [x] E15-04 Media library integration and rights metadata. — *Done: library images with alt text and rights checks, including UGC licences (D-152).*
- [x] E15-05 SEO inspector, redirects, sitemap and structured data validation. — *Done (D-152); structured data is generated for the site and FAQs.*
- [x] E15-06 Forms builder, spam defense, consent and submission inbox. — *Done (D-153).*
- [x] E15-07 Hosting/deployment adapter, isolated preview build and immutable releases. — *Done: Netlify and simulated hosts, sandboxed previews (D-148, D-151).*
- [x] E15-08 Custom domain verification, SSL status, publish/rollback and health monitoring. — *Done (D-151, D-154, D-156).*
- [ ] E15-09 Agency client brief, milestones, approvals and maintenance plans. — *Partly done: client name, milestones, approvals and maintenance plans (D-156); handover and export open (D-157).*

**Acceptance:** A site can be planned, edited, previewed, approved, deployed and rolled back without cross-tenant access or shared-process code execution.

## Epic E16 — UGC Content Creation & Creator Operations

- [x] E16-01 Creator directory and invited creator access. — *Done: Stage 11a (D-129).*
- [x] E16-02 UGC campaign brief, budget, deliverables and milestones. — *Done (D-130).*
- [x] E16-03 Agreements, talent releases and rights-grant data model. — *Done (D-131).*
- [x] E16-04 AI brief/script/shot-list generation and claim checks. — *Done (D-136).*
- [x] E16-05 Secure deliverable uploads, review comments, revisions and approvals. — *Done (D-132, D-134).*
- [ ] E16-06 Rights-aware asset library/distribution gates and expiry alerts. — *Partly done: library hand-off, publishing gates and expiry warnings (D-131, D-133); video in the library and usage tracking open (D-137).*
- [x] E16-07 Payment milestone tracking; defer escrow/marketplace payouts until legal/payment gate. — *Done (D-135); payouts deferred.*
- [x] E16-08 Synthetic content classification and required disclosure workflow. — *Done (D-132, D-133).*

**Acceptance:** Distribution is blocked if rights do not cover the requested channel, territory, duration, paid usage or derivative.

## Epic E17 — Social Media Automation Recipes

- [x] E17-01 Social trigger/action catalogue on shared workflow engine. — *Done (D-105, D-106).*
- [ ] E17-02 Prebuilt recipes for content scheduling, repurposing, social listening and reporting. — *Partly done: triage, FAQ replies, failed-post alert, weekly digest and keyword watch (D-115); scheduling and repurposing recipes open.*
- [x] E17-03 Comment/mention triage and AI reply drafting. — *Done for comments; mentions wait for a connector that supplies them.*
- [x] E17-04 Capability/permission/consent check at every external action. — *Done (D-108).*
- [x] E17-05 Frequency caps, duplicate/cooldown rules, quiet hours and kill switch. — *Done (D-110, D-113).*
- [x] E17-06 Dry-run preview, run history, audit and policy-denial explanations. — *Done (D-108, D-112).*

**Acceptance:** No unsupported, spammy or unconsented action is executed; idempotency and emergency stop tests pass.

## Epic E18 — Cross-service growth orchestration

- [x] E18-01 Unified brand service map: social accounts, Google locations, WhatsApp numbers, websites and UGC campaigns. — *Done: Stage 11e (D-164, D-165).*
- [x] E18-02 Cross-service campaign planning and shared asset/rights references. — *Done (D-166, D-169).*
- [ ] E18-03 Unified activity/audit center and notifications. — *Partly done: activity center (D-169); a unified notification center is open.*
- [x] E18-04 Cross-service metrics with source definitions and no false metric equivalence. — *Done (D-167).*
- [x] E18-05 Shared entitlements and provider-cost pass-through ledger. — *Done as a record-only ledger (D-168); charging is a commercial decision.*

**Acceptance:** A single brand workspace can coordinate services without bypassing each module's tenancy, permissions, consent or external provider gates.
