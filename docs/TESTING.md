# Quality Engineering & Test Strategy

## 1. Quality goals

Prove that user-visible workflows work end to end, data remains isolated, platform capability differences are respected, and retries/failures do not create duplicate external actions or charges. All important behavior must be testable without live social accounts.

## 2. Test layers

| Layer | Scope | Tools (recommended) | Merge gate |
|---|---|---|---|
| Static | type, style, formatting, dependency rules | PHPStan/Larastan, Pint, ESLint, TypeScript | zero new errors |
| Unit | domain rules, policies, value objects, transforms | PHPUnit/Pest, Vitest | changed code covered |
| Integration | DB, cache, queues, storage, mail, provider adapters | PHPUnit, Testcontainers/Compose | contract passes |
| API | auth, validation, pagination, error shapes, authorization | OpenAPI validation, HTTP tests | all changed endpoints tested |
| Component | accessible states and interactions | React Testing Library | critical components covered |
| E2E | key user journeys | Playwright | critical journeys green |
| Contract | social/AI provider request and response compatibility | recorded fixtures, schema tests | fixture suite green |
| Security | tenancy, SSRF, XSS, CSRF, token leakage, prompt injection | automated + manual | no critical/high open |
| Performance | feed, search, analytics, queue throughput | k6 or equivalent | agreed SLO met |
| Accessibility | keyboard, screen reader semantics, contrast, reduced motion | axe, manual | no critical violations |

## 3. Critical end-to-end journeys

1. Register, verify email, enable MFA, create personal workspace.
2. Create organization, invite member, assign role, revoke membership.
3. Create brand, add identity/voice/audience, review AI-extracted profile facts.
4. Connect a provider test account, inspect granted scopes and discovered capabilities, disconnect and reauthorize.
5. Discover feed items; filter, save, open source; request optional “Why am I seeing this?” explanation.
6. Create an idea, strategy, copy and media; edit/version, select platform variants and save draft.
7. Submit for approval, approve, schedule, publish through sandbox adapter and reconcile external status.
8. Simulate provider timeout after remote acceptance; prove reconciliation prevents duplicate publish.
9. Ingest comments/analytics and confirm source, timestamp and freshness metadata.
10. Run Assistant, Copilot and bounded Autopilot workflows; prove hard stops and kill switch.
11. Execute managed-AI and BYOK jobs; verify charge/reservation/ledger behavior and secret isolation.
12. Export tenant data and perform deletion/retention flow.

## 4. Required negative tests

- Cross-tenant ID substitution for every resource class.
- Role escalation and unauthorized approval/publishing.
- Unsupported account/content type action hidden in UI and rejected by API.
- Expired/revoked scope, missing scope and provider outage.
- Duplicate queue messages, retries, worker crashes and job lease expiry.
- Duplicate webhook event and out-of-order events.
- AI budget exhaustion, provider fallback, timeout, partial output and model deprecation.
- Prompt injection in feed posts, comments, URL page, image OCR/transcript and imported files.
- Rate-limit, quota reset and provider 429/5xx behavior.
- Upload polyglot, oversized file, unsupported codec and malicious filename.

## 5. Test data and environments

- Use deterministic factories and clearly labeled fixtures. Never display fixture data as live platform data.
- Maintain provider sandbox/test accounts where available. Store test credentials only in secret management.
- Use synthetic media and fictional brand/customer data. Do not copy real customer inboxes into lower environments.
- Provide a local Compose environment with MySQL, Redis and Mailpit. Use isolated test databases/buckets.
- Contract fixtures must include successful, denied, rate-limited, revoked, malformed and partial provider responses.

## 6. Test reliability

- Tests must not depend on wall-clock timing, live provider availability or shared mutable external accounts.
- Use frozen time, deterministic IDs where suitable, fake queue/storage and explicit idempotency keys.
- Parallel tests must use isolated database/cache prefixes.
- Flaky tests are defects. Quarantine only with owner, ticket and expiry date.

## 7. Coverage policy

Coverage percentage is a diagnostic, not the quality definition. Require strong tests for authorization, billing, publication, workflow transitions, tenant scoping and data deletion. As a starting threshold, enforce 80% line coverage for critical domain packages and 70% overall backend domain coverage; justify exceptions in the pull request.

## 8. Pull request checklist

- [ ] Acceptance criteria are linked to tests.
- [ ] Unit/integration/API tests added or updated.
- [ ] UI loading, empty, error, forbidden and success states verified.
- [ ] Accessibility keyboard and focus behavior checked.
- [ ] Tenant and role boundaries tested.
- [ ] Provider sandbox/fixture contract updated if needed.
- [ ] Migrations are reversible or have a documented forward-only reason.
- [ ] Observability and runbook updates included for operational changes.
- [ ] No secrets, real PII or unlicensed assets added.

## 9. Growth-service critical tests

- GBP API unapproved/zero quota, unverified location, policy-disabled automation, >30-day cache TTL, missing express consent, client disassociation and review reply moderation states.
- WhatsApp missing/withdrawn consent, suppression/STOP, unapproved template, template category mismatch, expired provider window, quality/limit block, duplicate webhook and inbound human handoff.
- Website cross-tenant domain/project/asset access, domain not verified, malicious form, stored XSS, SSRF, untrusted custom code, failed deployment rollback and leaked build secret.
- UGC missing/expired/wrong-territory/wrong-channel/paid-use rights, absent talent/music/location release, fake testimonial, unlabeled synthetic media and unauthorized creator payout.
- Social automation unsupported capability, user role revoked between enqueue/execute, duplicate event, quiet hours, per-recipient frequency caps, emergency stop and policy escalation.
