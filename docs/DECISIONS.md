# Product & Technical Decision Register

This register records decisions that affect product behavior or architecture. Add a date, decision owner, status and affected documents for every change. For architectural choices, add an ADR in `docs/adr/`.

## Accepted baseline decisions

| ID | Decision | Status | Rationale / consequence |
|---|---|---|---|
| D-001 | Product is AutoCanvas, a Social Media Operating System | Accepted | Unified discovery, management, creation, publishing, engagement and analytics. |
| D-002 | Global audience from individuals to enterprises and agencies | Accepted | Organization, personal workspace, brand and client hierarchy required. |
| D-003 | Subscription + usage billing + agency + white-label options | Accepted direction | Exact tiers/prices deferred to commercial validation. |
| D-004 | React + Vite + TypeScript frontend | Accepted | Responsive web-first experience. |
| D-005 | Laravel API with modular monolith | Accepted | Strong domain boundaries without premature microservices. |
| D-006 | MySQL primary relational store; Redis queues/cache | Accepted | Production persistence and asynchronous work. |
| D-007 | S3-compatible object storage | Accepted | Media assets and generated outputs. |
| D-008 | Multi-provider AI: OpenAI, Anthropic, Gemini | Accepted | Provider gateway, capability routing and evaluation. |
| D-009 | Managed AI and BYOK | Accepted | Clear billing route and secret encryption required. |
| D-010 | Assistant, Copilot and Autopilot | Accepted | Scoped, explicit policies and non-bypassable hard stops. |
| D-011 | Feed is default landing page | Accepted | Hybrid social feed and management command center. |
| D-012 | Broad authorized public discovery | Accepted | No private-feed scraping, auth bypass or unauthorized scraping. |
| D-013 | Support listed social channels through capability-based adapters | Accepted direction | Actual feature availability depends on platform permissions and approvals. |
| D-014 | Theme follows system with user override | Accepted | Light/dark/system, smooth but reduced-motion aware transition. |
| D-015 | English, Bangla, Banglish and additional languages | Accepted | Locale-aware interface/content; full RTL readiness. |
| D-016 | Complete product scope delivered in phases | Accepted | “Complete” is the target architecture, not a single big-bang release. |
| D-017 | Add Google Business Profile and Google Review Management | Accepted scope; API-policy gated | Requires verified access, third-party policy clarification, express consent and provider-specific retention. |
| D-018 | Add WhatsApp Business automation | Accepted | Cloud API, WABA/phone onboarding, consent/suppression, templates, webhooks, human handoff and cost controls. |
| D-019 | Add Website Studio / website development | Accepted | Brief-to-deployment workflow, CMS, SEO, domains, forms, isolated builds and rollback. |
| D-020 | Add UGC creation and creator operations | Accepted | Campaigns, creators, rights/releases, approvals, disclosures and rights-aware distribution. |
| D-021 | Add policy-aware social media automation | Accepted | Reuses shared workflow engine and per-account capabilities; anti-spam safeguards are mandatory. |

## Deferred implementation decisions

| ID | Question | Owner | Needed by |
|---|---|---|---|
| X-001 | Final subscription tiers, quotas and prices | Product/Finance | Before checkout beta |
| X-002 | Payment provider(s) by country | Finance/Engineering | Before paid launch |
| X-003 | Initial social connector priority and registered app owner | Product/Engineering | Phase 0–1 |
| X-004 | Search/discovery data vendors and licenses | Product/Legal | Phase 2 |
| X-005 | Image/video/voice generation vendors | Product/Engineering | Phase 3 |
| X-006 | Hosting region, cloud provider and data residency | Engineering/Legal | Before staging with user data |
| X-007 | White-label domain and enterprise SSO provider | Product/Engineering | Phase 6 |
| X-008 | Final RPO/RTO and service-level commitments | Engineering/Operations | Before production launch |
| X-009 | Retention periods per country and data class | Legal/Privacy | Before production launch |
| X-010 | Written Google GBP third-party SaaS access/policy interpretation | Product/Legal/Engineering | Before any client-side GBP programmatic feature |
| X-011 | WhatsApp Cloud API app review, onboarding and message pricing by market | Integrations/Legal/Finance | Before WhatsApp production send |
| X-012 | First website hosting/deployment provider and custom-code isolation policy | Engineering/Operations | Before website deployment epic |
| X-013 | UGC creator agreement, usage-rights templates and payout model | Product/Legal/Finance | Before UGC marketplace or payouts |

## Change procedure

1. Describe problem and options.
2. Identify affected product, data, API, UI, security, cost and migration surfaces.
3. Make recommendation and record consequences.
4. Obtain required product/security/legal approvals.
5. Update affected docs and OpenAPI/schema in the same pull request.
6. Mark superseded decisions and link the replacing decision/ADR.

## Stage 0 engineering decisions (12 Dec 2026)

| ID | Decision | Status | Rationale / consequence |
|---|---|---|---|
| D-022 | Monorepo at `autocanvas/` with pnpm workspaces (`apps/web`, `packages/*`); Laravel app in `apps/api` managed by Composer | Accepted | Matches `START_HERE.md` layout. |
| D-023 | Pinned toolchain: PHP ~8.5.0, Laravel 13.x, Node 24 LTS (`.nvmrc`, `engines`), pnpm 12.29, MySQL 8.4, Redis 7.4 | Accepted | Pack baseline. Node 26 not adopted until all dependencies are validated. |
| D-024 | PHP quality tools: Pint (Laravel preset + strict types), Larastan level 8 on app code, Pest for tests | Accepted | Pest closures cannot be typed by PHPStan, so `tests/` is excluded from static analysis. |
| D-025 | Web lint uses oxlint (with React, jsx-a11y and Vitest plugins) instead of ESLint; formatting by Prettier | Accepted | Current Vite template default; much faster. Revisit if a needed ESLint-only rule appears. |
| D-026 | Web app on TypeScript 7 (native compiler); `packages/api-client` pins TypeScript 5.9 | Accepted | `openapi-typescript` needs the TypeScript 5 JavaScript API, which TS 7 does not expose. Re-unify when the generator supports TS 7. |
| D-027 | API client generated by `openapi-typescript` + `openapi-fetch`; generated file is committed and CI fails on drift | Accepted | Reviewable contract changes; no hand-edited DTOs. |
| D-028 | Redis client `predis` in local/CI | Accepted | Works on Windows without a PHP extension. Production images may switch to `phpredis`. |
| D-029 | CI on GitHub Actions: PHP tests against MySQL/Redis services, contract lint, client drift check, gitleaks, Composer/pnpm audits; Dependabot weekly | Accepted | Implements E00-03. |
| D-030 | Dependency install scripts denied by default (`allowBuilds` in `pnpm-workspace.yaml`); `@scarf/scarf` telemetry explicitly denied | Accepted | Supply-chain hygiene. |

## Stage 1 decisions (12 Dec 2026)

| ID | Decision | Status | Rationale / consequence |
|---|---|---|---|
| D-031 | Web stack: React Router 8 data router, TanStack Query, react-i18next with type-checked keys, Radix primitives (`radix-ui`), `cmdk` command palette, Tailwind v4 with CSS-variable tokens, `tailwind-merge`, Lucide icons, self-hosted Inter | Accepted | Accessible primitives and typed translation keys from day one. `cn()` teaches tailwind-merge the token names. |
| D-032 | In development Vite proxies `/api` to Laravel so the SPA and API share an origin | Accepted | First-party Sanctum cookies with no CORS. Production must also be same-site; decide with hosting (X-006). |
| D-033 | Every response carries `X-Request-Id` (a safe client value is echoed, otherwise `req_<ulid>`). The ID is in the error envelope and in Laravel `Context`, so it reaches logs and queued jobs. Deployed environments log JSON lines to stderr (`LOG_STACK=json`) | Accepted | Implements E01-05/E01-06 correlation. |
| D-034 | All `/api/*` failures use the standard envelope through one renderer. Unexpected errors return a generic message; details go only to logs | Accepted | No stack traces, SQL or provider details reach clients. |
| D-035 | Readiness checks the database and cache only; object storage joins in Stage 3. Failure reasons are logged, never returned | Accepted | The probe is unauthenticated. |
| D-036 | Unbuilt modules render an honest "not built yet / planned for Stage N" page. The default landing stays `/social-hub` (D-011) even before the feed exists | Accepted | No false affordances. Unavailable actions use `aria-disabled` plus a described reason instead of `disabled`. |
| D-037 | Theme preference is stored in `localStorage` (`autocanvas.theme`) and applied pre-paint by an inline script | Accepted | Move to `user_preferences.theme_mode` once accounts exist (Stage 2). The inline script needs a CSP hash before production. |

## Stage 2 decisions (12 Dec 2026)

| ID | Decision | Status | Rationale / consequence |
|---|---|---|---|
| D-038 | Laravel Fortify (headless, `/api/v1/auth`) provides sign-in, password reset and change, password confirmation and TOTP two-factor with recovery codes. Registration, email verification and profile updates are custom endpoints | Accepted | A maintained implementation for the sensitive flows (SECURITY.md §2). The custom parts exist to prevent account enumeration. |
| D-039 | No account enumeration: registration always answers 202 (existing addresses get a notice email instead, with comparable work done). Password reset always answers the same. Sign-in failures share one message. Registration does not sign the user in | Accepted | SECURITY.md §2. Flow: sign up → verify email → sign in. |
| D-040 | Email links put secrets in the URL fragment (`#…`), so they never reach server logs or Referer headers. Verification links use relative signatures (60 min). Invitation tokens are stored only as SHA-256 hashes and expire after 7 days | Accepted | The web app reads the fragment and clears it from the address bar. |
| D-041 | Tenancy: `{workspace}` routes resolve the caller's **active** membership. Non-members get 404 (never 403). Every route declares `permission:<key>`. Child IDs bind through the workspace (scoped bindings). The client's active-workspace choice is a UI preference only | Accepted | Each new workspace endpoint must join `CrossTenantIsolationTest` (both the 404 check and the owner positive control). |
| D-042 | System roles owner/admin/editor/contributor/viewer over the 17 permission keys (`PermissionCatalog`). Members cannot change their own roles. Only owners grant or remove the owner role or invite owners. A workspace always keeps at least one owner | Accepted | Custom per-workspace roles are supported by the schema; there is no UI for them yet. |
| D-043 | Two-factor: required for owners/admins of organization workspaces, and for all members when a workspace sets `mfa_required` (only a member who has two-factor can turn this on). Without it, reads work and writes return `403 mfa.required` | Accepted | People are never locked out of seeing what to fix. |
| D-044 | A verified email is required to create organizations and to send or accept invitations | Accepted | Limits abuse of invitation email. |
| D-045 | Sessions use the database driver, so users can list and end sessions. Clients see only an HMAC of the session ID. Password reset ends all sessions; a password change ends all other sessions; both rotate the remember-me token | Accepted | Replaces Redis sessions from Stage 0. |
| D-046 | Audit log: append-only model (updates and deletes throw), IPs stored as an HMAC, secret-looking metadata keys redacted, request ID recorded. Account-level events have no workspace | Accepted | Workspace events are visible to holders of `audit.view`. |
| D-047 | Password rule: 12–128 characters, no composition rules, no external breach-check call | Accepted for now | NIST 800-63B length guidance. A k-anonymity breach check would send data to a third party, so it needs a privacy decision first. |
| D-048 | Web forms use React Hook Form + Zod (ARCHITECTURE.md §2). Server 422 field errors map onto fields; other failures show a form alert with the request reference | Accepted | |

## Stage 3 decisions (13 Dec 2026)

| ID | Decision | Status | Rationale / consequence |
|---|---|---|---|
| D-049 | Local S3-compatible storage is SeaweedFS 4.57 (`infrastructure/docker-compose.dev.yml`), not MinIO | Accepted | The `minio/minio` image is no longer published. SeaweedFS is maintained and supports presigned URLs and bucket CORS. Deployed environments use real S3 or an equivalent; app code only sees the `MediaStorage` interface (ADR-0003). |
| D-050 | Media uploads go directly from the browser to storage through a short-lived presigned PUT (15 min). The API first checks the declared type (JPEG/PNG/WebP/GIF), size (20 MB) and workspace quota (5 GB default). A queued job on the `media` queue then inspects the real bytes (finfo type sniffing, dimensions, 40 MP decompression-bomb cap) before anything is `ready` | Accepted | Avoids PHP upload limits and scales to video later. The declared type and filename are never trusted. |
| D-051 | Storage keys are opaque and tenant-prefixed (`workspaces/{id}/media/{asset}/original`). Filenames are display-only and sanitized. The bucket is private, and files are reached only through 10-minute signed URLs issued to authorized members | Accepted | SECURITY.md §6. |
| D-052 | Brand profiles are stored as one immutable JSON document per version (`brand_profile_versions`), not the separate per-section tables sketched in DATA_MODEL.md §3. There is at most one draft per brand. Saves carry a revision for conflict detection (409). Approving supersedes the previous version, which is kept | Accepted | Snapshots are trivially reproducible for AI grounding (jobs reference a version id); sections are validated by the API schema. Revisit if per-section querying is needed. |
| D-053 | Each claim records its source (manual, website, document, ai). Manual claims are confirmed by definition; others block approval (`brand.unconfirmed_facts`) until a person confirms them | Accepted | Implements E04-06 "approval of extracted facts" ahead of website extraction (Stage 7). |
| D-054 | Permissions: brands use `brand.view`/`brand.manage`; media listing uses `brand.view`, uploads `content.create`, metadata edits `content.edit`, deletion `content.delete` | Accepted | Contributors can upload but not delete. |
| D-055 | Readiness now checks media storage too (`checks.storage`) | Accepted | Supersedes the "storage joins in Stage 3" note in D-035. |
| D-056 | Known gaps: uploaded originals keep their EXIF metadata (including possible GPS location); abandoned `pending` uploads are not yet cleaned up | Partly resolved | EXIF is now stripped before publishing (D-069). Still open: originals in the library keep EXIF, and stale pending uploads are not cleaned up. |

## Stage 4 decisions (13 Dec 2026)

| ID | Decision | Status | Rationale / consequence |
|---|---|---|---|
| D-057 | The provider catalog is code (`ConnectorRegistry` + `config/connectors.php`), not a `social_providers` table. Real networks are listed honestly as `app_review_required` until their adapter exists and the app passes review for that environment | Accepted | No false affordances: the UI shows why each network can't be connected yet. |
| D-058 | The "AutoCanvas Test Network" is the only connectable provider for now (kickoff choice: fixtures first). It runs a real OAuth shape: state, PKCE S256 verified on exchange, refresh and revoke. Its scenarios (full, limited, personal, expiring) cover the success and denial paths. It is disabled in production and always labelled as simulated | Accepted | The first real connector is chosen once an app review is under way (X-003). |
| D-059 | OAuth state is a random token stored only as a SHA-256 hash. It is single use (consumed atomically), lasts 10 minutes, and is bound to the user, workspace, provider and optional brand. The callback is a browser route in the `web` middleware group: the signed-in session must match the state's user, and `connection.manage` is re-checked at callback time | Accepted | Defends against CSRF, replay and permission changes mid-flow. Outcomes return to the web app as stable codes; tokens and provider responses are never shown. |
| D-060 | Provider tokens are encrypted by a `SecretVault`. Locally this is AES-256-GCM with a dedicated key (`APP_ENCRYPTION_KEY`, or one derived from APP_KEY via HKDF outside production). Production must use a managed KMS driver. Ciphertext carries a key version for rotation. Credentials sit in their own table, are hidden from serialization, and are never queued | Accepted | SECURITY.md §4. KMS adapter to be added with hosting (X-006). |
| D-061 | Capabilities are stored per account with a status, a plain-language reason, required scopes and a 24-hour expiry. `CapabilityGuard::ensure()` is the server-side check before any external action; stale, unknown or non-active connections count as unavailable (409 `capability.unavailable`) | Accepted | Publishing (Stage 5) must call it immediately before acting. |
| D-062 | Tokens are refreshed ahead of expiry (scheduled every 10 minutes, and on demand) under a cache lock. A refused refresh marks the connection `needs_reauthorization`, sets its capabilities to unknown, audits it and notifies the person who connected it | Accepted | Requires the Laravel scheduler in deployed environments. |
| D-063 | MySQL identifier limit: long composite index names are named explicitly | Accepted | Found while migrating MySQL locally; SQLite tests would not catch it. CI runs MySQL. |

## Stage 5 decisions (14 Dec 2026)

| ID | Decision | Status | Rationale / consequence |
|---|---|---|---|
| D-064 | Content is a `content_items` row pointing at immutable `content_versions` (text, media ids, destinations with optional per-account text). Every save makes a new version; saves carry `base_version_id`, and a stale base is a 409 `content.version_conflict` | Accepted | Approvals and publishes reference an exact version, so what was approved is what goes out. |
| D-065 | Approval binds to one version. Any edit counts as material: it ends earlier approvals, cancels scheduled publishing and returns the item to draft. Authors can't approve their own version unless the workspace enables `allow_self_approval` (on by default for personal workspaces, off for organizations) | Accepted | Simple and safe; finer "non-material edit" rules can come later if teams ask. |
| D-066 | Each (content version × account) is a `publishing_destinations` row that is its own outbox entry and state machine: scheduled → publishing → provider_processing → published, or failed / unknown_outcome / needs_reauthorization / cancelled. A worker claims a row atomically (conditional UPDATE with a 5-minute lock), so duplicate jobs or two schedulers can't both send it | Accepted | No separate outbox table: the row is written in the same transaction as the schedule. `publishing:dispatch-due` runs every minute. |
| D-067 | Each destination has one idempotency key for its whole life, sent on every attempt. If the network's answer is lost (timeout, crashed worker), the row becomes `unknown_outcome` and is never resent blindly: AutoCanvas asks the network (`reconcile`) and resends only if the post definitely doesn't exist. Rate limits retry with backoff (≥ 30 s, doubling, honouring Retry-After) up to 3 attempts | Accepted | PUBLISHING_RELIABILITY.md: "never retry blindly". The UI offers "Check status", not "Retry", for unknown outcomes. |
| D-068 | Immediately before sending, the engine re-checks approval of the exact version, the capability (`CapabilityGuard`), account and brand match, and content rules. Real networks also need `FEATURE_SOCIAL_PUBLISHING`; until then only the test network can publish | Accepted | Permissions and access can change between scheduling and sending. |
| D-069 | Images are re-encoded into a `publish` rendition before leaving AutoCanvas, which drops EXIF/GPS metadata. GIFs pass through unchanged for now. Images with unknown usage rights block publishing | Accepted | Partly resolves D-056. |
| D-070 | A post can only go to accounts assigned to its brand. Scheduling takes a local time plus an IANA time zone (default: the brand's), stored as UTC with the zone kept for display; times must be in the future and within 365 days | Accepted | Prevents cross-brand posting mistakes and daylight-saving confusion. |
| D-071 | The test network simulates outcomes from markers in the post text: `[tn:timeout]`, `[tn:processing]`, `[tn:ratelimit]`, `[tn:reject]` | Accepted | Lets people and tests exercise every failure path without a real network. Local only, like the rest of the test network. |
| D-072 | Running AutoCanvas now needs the `publishing` queue and the Laravel scheduler (`schedule:work` locally, cron in deployment) | Accepted | Scheduled posts don't go out without the scheduler. |

## Stage 6 decisions (14 Dec 2026)

| ID | Decision | Status | Rationale / consequence |
|---|---|---|---|
| D-073 | The first real feed source is RSS/Atom, which sites publish for readers to consume (INTEGRATIONS.md §7: user-submitted URLs and permitted public sources). Connected accounts become sources automatically when their network grants `feed.read_connected`; today that's only the test network, labelled "Simulated". No scraping, and no public social search until a licensed or approved provider is chosen | Accepted | The feed shows real content without bending any network's terms. Discover is honest that it only covers collected posts. |
| D-074 | Feed items are stored per workspace (`feed_items.workspace_id`), not globally shared across tenants as DATA_MODEL.md §5 sketches. Dedupe is per workspace, by normalized canonical URL (tracking parameters dropped) or source + external id | Accepted | Simpler isolation: every query is tenant-scoped like the rest of the app. Revisit if storage of popular feeds becomes significant. |
| D-075 | User-supplied URLs go through `SafeFetcher`: http(s) on ports 80/443 only, no credentials in URLs, every resolved address must be public (private, loopback, link-local, metadata, CGNAT, multicast, reserved, and IPv4 embedded in IPv6 are blocked), the connection is pinned to the checked IP (`CURLOPT_RESOLVE`, defeats DNS rebinding), each redirect is re-checked (max 3), 2 MB and 10-second limits, and the content type must match | Accepted | SECURITY.md §3. Feeds are parsed with no DTDs (blocks XXE and entity expansion), and stored as plain text only; the UI never renders feed HTML or remote images. |
| D-076 | Ranking v1 is a transparent weighted sum: freshness 35% (48-hour half-life), brand relevance 25% (approved-profile pillars, products, preferred terms and competitors), followed topics 20%, source feedback 20% (team saves and personal more-like-this or not-relevant). Engagement counts are not used because networks count them differently. "Why am I seeing this?" shows reasons built only from this evidence, the features and the weights, and says so when evidence is thin | Accepted | Design.md §4.2. Raw scores are visible to the person; nothing is hidden. |
| D-077 | Saves are shared with the team (needs `content.create`); hide/not-relevant/more-like-this, followed topics and saved filter views are personal, and "Reset personalization" forgets feedback and topics | Accepted | E07-03 / E07-04. |
| D-078 | Sources are fetched every 30 minutes (conditional GET with ETag/Last-Modified for RSS, provider cursors for connected accounts). Failures back off 30 min → 24 h; after 5 in a row the source shows "Not updating" with the reason. Adding or changing sources needs `brand.manage`; reading needs `brand.view` | Accepted | E07-02, E07-07. Needs the `feeds` queue and the scheduler. |
| D-079 | Feed items are kept 90 days unless saved (`feeds:prune`, daily). Removing a followed feed removes its items, including saved ones; the UI warns first | Accepted | DATA_GOVERNANCE.md retention. |
| D-080 | "Create from this" opens the composer with the source's title and an "Inspired by <source>: <url>" line, so attribution travels with the idea | Accepted | Design.md principle 2: discovery leads to action without losing context. |

## Stage 7 decisions (14 Dec 2026)

| ID | Decision | Status | Rationale / consequence |
|---|---|---|---|
| D-081 | One internal `AiTextProvider` contract with four adapters: a labelled **simulated** provider (local and tests, off in production), **Anthropic** through the official `anthropic-ai/sdk` PHP SDK (default model `claude-opus-5-5`, effort `low` for short copy, server-side refusal fallback on), and **OpenAI** and **Gemini** over HTTPS (no official PHP SDK in our toolchain). Features never call a vendor SDK directly | Accepted | AI_SYSTEM.md §2. OpenAI and Gemini have no default model: the server owner sets the model and price in `.env` |
| D-082 | The model catalog and prices are configuration (`config/ai.php`) with a source and verification date. Managed (credit) use is refused when a provider has no model, no AutoCanvas key, no price, or a price older than 120 days; the reason is shown in the UI | Accepted | "Do not hard-code provider prices… if the price is unknown or stale, don't show false precision" (AI_SYSTEM.md §2, BILLING.md §4) |
| D-083 | Billing routes: **managed** (AutoCanvas pays the provider, workspace pays credits) and **byok** (workspace's own key; provider bills them; metered, not charged). `auto` uses a usable workspace key, otherwise credits; an explicit choice is never switched, and every job records its route | Accepted | User decision (14 Dec 2026): both. AI_SYSTEM.md §3 |
| D-084 | Credits: 1 credit = USD 0.001, stored as integers. Each workspace gets **2,500 trial credits per calendar month (UTC)**; unused trial credits expire at month end. Real plans and purchased credits come in Stage 10 | Accepted | User decision: small free allowance. Roughly 100+ short Claude generations a month |
| D-085 | Credit ledger is append-only (`credit_ledger`; updates/deletes throw): grant, expiry, reservation, release, charge, and zero-credit usage entries for own-key runs. Each entry has a unique idempotency key and is written under a lock on the workspace row, so concurrent jobs can't spend the same credits and retries can't charge twice | Accepted | BILLING.md §3, §7, §9 |
| D-086 | Before a managed run, credits for the real prompt plus the maximum output (4,000 tokens) are reserved; after it, the reservation is released and actual token usage is charged. Failures release everything; a run stuck over 15 minutes is failed and released (`ai:recover-stuck`) | Accepted | Reserve → run → reconcile (BILLING.md §4). Actual can't exceed the reservation by more than the input estimate's error |
| D-087 | Grounding uses only the **approved** brand profile version (unconfirmed claims are left out); generating for a brand without one is refused. Each job records the profile version, template version (`social-copy@1`, `post-ideas@1`, `rewrite@1`) and source feed items | Accepted | AI_SYSTEM.md §5 |
| D-088 | Prompt-injection defences: system rules, team instructions and untrusted source text sit in separate delimited sections; the model is told never to follow instructions in sources; `<` and `>` in all user and source text are neutralized so nothing can close or open a section | Accepted | AI_SYSTEM.md §6, SECURITY.md. Covered by tests |
| D-089 | Outputs are checked, not trusted: too long for the chosen accounts, uses an avoided term, contains a link not from the sources, or truncated. AI drafts open in the composer as ordinary drafts that still need approval; AI never publishes | Accepted | AI_SYSTEM.md §6, §11 |
| D-090 | Workspace keys need `connection.manage`, are encrypted with `SecretVault`, tested on save, shown only as a 4-character hint, and audited (added/rotated/deleted). A key the provider rejects is marked invalid automatically. Generating needs `content.create`; the ledger is visible to people who manage the workspace or billing | Accepted | AI_SYSTEM.md §3, §10 |
| D-091 | Not yet: research/strategy tasks, image/video/voice adapters (E08-08), formal evaluation sets and moderation (E08-09), low-balance notifications, password re-confirmation before saving a key (the web app has no confirmation prompt yet) | Open | Carried forward |
| D-092 | `predis/predis` updated to 3.8.1 for a low-severity advisory published 14 Dec 2026 | Accepted | `composer audit` clean |

## Stage 8 decisions (15 Dec 2026)

| ID | Decision | Status | Rationale / consequence |
|---|---|---|---|
| D-093 | Comments are internal threads on a post (`content_comments`), tagged with the version they were written on. Mentions are chosen from members who can see the workspace's content and notify them; authors and editors can resolve, only authors delete (audited) | Accepted | E09-02. Comments are never published |
| D-094 | Sending a post for review can name one reviewer (someone else who holds `content.approve`). Only that person is notified; any approver can still decide | Accepted | Guidance, not a lock: avoids stuck reviews when someone is away |
| D-095 | Notification preferences per person and type (in-app and email) for review requests, mentions, changes requested, approvals, failed publishing and inbox assignments. Defaults: everything in-app; email for all but approvals. Security emails (sign-in, invitations, verification) aren't configurable | Accepted | E09-03 |
| D-096 | Inbox model: each top-level comment on a connected account's post is a conversation; replies are messages. Comments are pulled every 5 minutes through `InboxConnector` with per-account checkpoints (`provider_sync_states`), and a new comment reopens a finished conversation. Comment text is untrusted plain text | Accepted | E09-04. The test network supplies simulated comments, including one prompt-injection attempt |
| D-097 | Replies are sent only by a person with `inbox.moderate`, after re-checking the account's `comments.reply` capability. Each reply keeps one idempotency key; an unconfirmed send can only be retried with the same text (409 `inbox.check_first` otherwise). AI suggestions (template `comment-reply@1`, comment in an untrusted section) go through the AI gateway and credits and never send | Accepted | E09-05, AI_SYSTEM.md §11 |
| D-098 | The whole inbox needs `inbox.moderate` (editors and up); assignment is limited to people who hold it and notifies them. Contributors drafting replies for approval is deferred | Accepted | Simple, safe default for customer conversations |
| D-099 | Metric dictionary in code (`MetricCatalog`, version v1): account metrics (followers, impressions, engagements) and post lifetime metrics (impressions, likes, comments) come from the network and are marked not comparable across networks; "posts published" is counted by AutoCanvas and comparable. Numbers are shown per account and never summed across networks | Accepted | E10-01, Design.md §4.9 |
| D-100 | Analytics are pulled hourly through `AnalyticsConnector`: complete UTC days only (30 days back on first pull, the last two days re-read for revisions) and lifetime numbers for posts AutoCanvas published in the last 90 days. Stored as one row per account or post, metric and period, updated in place | Accepted | E10-02. Days are UTC and labelled as such |
| D-101 | Every metric shows one of three states: **available**, **unavailable** (with the capability's reason) or **not collected** (missing days are gaps, never zero). Charts are single-series lines with a hover crosshair and a table view; the line colour is a dedicated `--chart-1` token validated for both themes | Accepted | Design.md §4.9, dataviz method |
| D-102 | CSV export needs `analytics.export`, is rate-limited and audited, includes each metric's definition, source, simulated flag, capture time and definition version, and escapes cells that start with formula characters | Accepted | E10-05; prevents spreadsheet formula injection |
| D-103 | Not yet: AI insights on analytics (E10-06), client workspaces and role templates (E09-01), tasks beyond reviewer assignment, saved replies, private messages | Open | Carried forward |
| D-104 | Account permission checks (24-hour expiry, D-061) are renewed hourly by `connections:recheck-capabilities` for connections expiring within two hours. `CapabilityGuard::reason()` is the single source for "why not", so screens show the same reason the server enforces, including "Account permissions need re-checking" | Accepted | Found in the Stage 8 browser check: without it, inbox and analytics pulls silently stopped a day after connecting |

## Stage 9 decisions (15 Dec 2026)

| ID | Decision | Status | Rationale / consequence |
|---|---|---|---|
| D-105 | A workflow is one trigger, optional conditions, up to 8 actions, guardrails, an account scope and an Autopilot allowlist, stored as immutable versions. The catalog (triggers, conditions, actions, modes) lives in code; definitions are validated on the server and the editor is only a view of them. Changing the steps of an active workflow creates a new version and pauses it until someone activates it again | Accepted | E11-01/02. Old runs keep pointing at the version they ran |
| D-106 | Triggers come only from events AutoCanvas itself verified: manual, schedule, new comment (inbox pull), post published or failed (publishing engine), and keyword in a followed feed. Events from before activation are ignored, so turning a workflow on never replays history | Accepted | E17-01. Webhook triggers wait for real connectors |
| D-107 | Runs are unique per workflow and event key, and steps per idempotency key, so the same comment never starts two runs. Steps run under a lease on the `automation` queue; `automation:tick` (every minute) starts scheduled runs and resumes waiting ones | Accepted | E11-03 |
| D-108 | Before every step the policy evaluator re-checks, in order: emergency stop, workflow still active, the activator's current permissions (and they can never exceed what was recorded at activation), approver permissions, account and account pause, scope, capability, draft present and content checks, autonomy mode, caps, quiet hours, duplicate reply, cooldown and AI budget. The outcome is allow, ask a person, wait or block, with every check and its reason stored on the step | Accepted | E11-04, E17-04/06. One code path for real runs, approvals and dry runs |
| D-109 | Modes: **Assistant** prepares and recommends, a person decides every outside action; **Copilot** runs routine internal steps and asks before outside actions; **Autopilot** runs only allowlisted outside actions without asking, and only an owner or admin (workspace.manage) can turn it on. Caps, quiet hours, scope and capabilities apply in every mode | Accepted | D-010. Allowlists hold outside actions only |
| D-110 | Caps count completed outside actions per workflow per day and week (internal steps such as AI drafts don't count); AI spend has its own daily credit cap. Quiet hours and cooldowns make a step wait (with a resume time) instead of failing; one conversation never gets two automated replies | Accepted | E11-05, E17-05 |
| D-111 | Approvals go to the person who activated the workflow (in-app and email, type `automation.approval_needed`) and appear for anyone allowed to make that decision. Approving re-runs the policy with the approver's permissions; declining stops the run. Outside actions are audited with the policy decision | Accepted | E11-05/06 |
| D-112 | Dry run evaluates every step against the latest fitting event (or a sample) and stores the decisions on a run marked as a dry run. It sends, creates and charges nothing | Accepted | E11-06, E17-06 |
| D-113 | Emergency stop for the whole workspace and a pause per account, both audited and taking effect at the next step of running workflows | Accepted | E11-06, E17-05 |
| D-114 | Comment and feed text in an event is sanitized to whitelisted plain-text fields and only ever reaches an AI prompt as quoted data. It cannot change a workflow's actions, recipients, scope or mode; drafted replies still pass content checks and the approval rules. A test sends an injected instruction through a full run | Accepted | E11-07. Not yet a formal evaluation set |
| D-115 | Recipes: comment triage, FAQ replies, failed-post alert, weekly digest and keyword watch. They create drafts in Assistant mode; nothing runs until someone activates it | Accepted | E17-02/03 |
| D-116 | Not yet: recipes for scheduling and repurposing content, webhook and mention triggers, branching and waits inside workflows, a visual canvas editor, formal injection evaluation sets | Open | Carried forward |

## Stage 10 decisions (15 Dec 2026)

| ID | Decision | Status | Rationale / consequence |
|---|---|---|---|
| D-117 | Plans are commercial configuration in `config/plans.php`: Free, Creator, Pro and Agency, with **placeholder** prices shown as such until commercial validation (D-003). Features never hard-code limits; one `Entitlements` service answers what a workspace may do (`null` = unlimited). A workspace without a live subscription is on Free | Accepted | BILLING.md §1–§2. Prices and limits change without code changes to features |
| D-118 | Limits are checked where things are created: team members (members plus pending invitations), brands, connected accounts, posts scheduled per month (each account a post goes to counts once; rescheduling doesn't double-count), active workflows, client workspaces and white-label. Going over returns 402 `plan.limit_reached` naming the limit, the current use and what to do next. Nothing is dropped: accounts discovered beyond the limit are kept as `over_limit`, and after a downgrade existing data stays while new additions are blocked | Accepted | BILLING.md §2 |
| D-119 | AI credits: each plan grants a monthly allowance (an upgrade tops the current month up); purchased credit packs never expire. The allowance is used first and only its unused part expires at the month's end. This order is shown on the Billing page | Accepted | BILLING.md §7. Replaces the flat trial allowance of D-085 |
| D-120 | Payment adapter (`PaymentGateway`): Stripe (Checkout, subscriptions, customer portal; REST with idempotency keys; Stripe Tax behind `STRIPE_AUTOMATIC_TAX`, off by default) and a simulated gateway for local use and tests. `BILLING_GATEWAY` picks one; the simulated endpoints and webhooks are off when it isn't `simulated` | Accepted | BILLING.md §6. Stripe chosen as first gateway; tax, invoicing and local rails remain launch decisions per market |
| D-121 | Webhooks are verified by signature (Stripe: HMAC over timestamp and payload, 5-minute tolerance), stored once per gateway and event id, and applied in a transaction. A failed event can be retried; an older state change than one already applied is ignored; checkout outcomes only count for sessions AutoCanvas started. Returning from checkout proves nothing: the plan changes when the gateway's event arrives | Accepted | BILLING.md §6, §9 |
| D-122 | Subscription states are ours: incomplete, trialing, active, past_due, grace_period, suspended, cancelled, expired. A failed payment starts a 7-day grace period (plan kept, billing managers notified); then the workspace is suspended to Free limits without deleting anything; a later payment restores it. Cancelling takes effect at the end of the paid period. Hourly `billing:tick` applies time-based changes | Accepted | BILLING.md §6 |
| D-123 | Invoices come from the gateway (amounts in integer minor units, with the provider's hosted link). AutoCanvas doesn't calculate tax itself | Accepted | BILLING.md §3, §6 |
| D-124 | Agencies (plans with `client_workspaces`) create client workspaces in their organization and give each explicit limits for team members, brands, connected accounts and monthly AI credits, within per-client caps and a monthly credit total. Other limits follow the agency's plan; nothing is pooled. If the agency's plan lapses, clients fall back to Free. Releasing a client hands the workspace over intact on its own Free plan. Downgrading below the number of clients is refused | Accepted | BILLING.md §8 |
| D-125 | White-label (Agency plan): brand name, logo from the media library, accent colour and support email, shown in the workspace itself and its client workspaces. The accent must give white text at least 4.5:1 contrast and applies in the light theme only. A custom domain is verified by a TXT record at `_autocanvas-verify.<domain>`; a verified domain belongs to one workspace. Serving the app on that domain is a deployment step | Accepted | BILLING.md §8, Design.md accessibility |
| D-126 | Everyone in a workspace sees its plan, limits and credits; subscriptions, credit purchases and invoices need `billing.manage` (owners); client workspaces and white-label need `workspace.manage`. Client workspaces can't buy plans: their agency bills them | Accepted | Permission catalog |
| D-127 | Not yet: other gateways and local payment rails, per-country tax setup, proration previews, trials, seat add-ons, refunds and chargebacks as ledger entries, a usage-export reconciliation report, enforcing analytics history length, branded sign-in pages and emails per domain | Open | Carried forward |

## Stage 11a decisions — UGC (16 Dec 2026)

| ID | Decision | Status | Rationale / consequence |
|---|---|---|---|
| D-128 | Stage 11 is split into sub-stages, one epic each, in this order: UGC (11a), WhatsApp (11b), Website Studio (11c), GBP & Reviews (11d, fixture-only until Google policy clearance), cross-service orchestration (11e). Each ships behind a feature flag in `config/features.php` (on outside production, off in production until deliberately enabled); a flagged service's routes answer 404 while it's off, and the workspace lists the flags that are on | Accepted | Same flow per sub-stage as earlier stages |
| D-129 | UGC starts with invited creators only (UGC_CREATION.md §9): no marketplace, discovery scoring, escrow or payouts. Creators join the workspace with a new **Creator** role (`ugc.submit` only) that shows them just the campaigns they're part of, takes no team seat, and never exposes budgets, other creators, the brand's proof files or payment references. Running campaigns needs `ugc.manage` (owners, admins, editors) | Accepted | Reuses accounts, invitations and permission checks; creator data stays access-controlled |
| D-130 | A campaign stays a draft until its brief, budget, a future deadline and the expected rights (channels, territories, term) are complete; an open campaign can't be edited back to incomplete | Accepted | UGC_CREATION.md §8 |
| D-131 | Licences are first-class records: channels, territories, dates, paid use, whitelisting, exclusivity, edits and sublicensing. A licence becomes active when the creator accepts the exact terms in AutoCanvas (a hash of the terms plus hashed IP and user agent are kept) or when the brand records an agreement signed elsewhere, which requires the signed file. Releases (talent, likeness and voice, location, music, third-party) are recorded with optional proof. A daily `ugc:rights-check` warns the brand team 14 days before a licence ends | Accepted | UGC_CREATION.md §6, LEGAL_COMPLIANCE.md §8 |
| D-132 | Submissions keep every revision (source file, submitter, time) and carry an honest classification (shot by the creator, AI-edited, synthetic, scripted) and a disclosure. Paid or AI-made work needs a disclosure; testimonials need substantiation; synthetic content needs a recorded likeness and voice consent. Approval also needs a current licence the creator agreed to | Accepted | UGC_CREATION.md §4, §8 |
| D-133 | Approved images can be added to the content library, carrying the licence link, classification and disclosure. Publishing then blocks the post if the licence doesn't cover that network or date, or if the disclosure isn't in the text, and warns when the licence covers only some territories. This is checked when scheduling and again just before publishing | Accepted | UGC_CREATION.md §3: an asset isn't publishable unless the use is covered |
| D-134 | Creator uploads and proof files are media assets with their own origin (`ugc`, `evidence`), kept out of the content library and its endpoints. Creator submissions may be video (mp4, mov, webm, up to 500 MB); proof may be PDF; these are checked by content sniffing and stored without image processing. The library itself stays images-only for now | Accepted | Video publishing waits for media processing (E08-08) |
| D-135 | Creator payments are tracked as milestones paid outside AutoCanvas; one is marked paid only with a payment reference or proof file | Accepted | UGC_CREATION.md §5, §8 |
| D-136 | AI can draft the creator brief (task `ugc_script`: hooks, script, shot list) from the approved brand profile; it marks where the creator speaks in their own words and never writes testimonials. Every AI output is now also checked for testimonial-style claims | Accepted | AI_SYSTEM.md, UGC_CREATION.md §4 |
| D-137 | Not yet: creator marketplace and applications, escrow and payouts, video in the content library, usage tracking per published post and an expiry dashboard, data export for creators, translated captions for creator videos | Open | Carried forward |
