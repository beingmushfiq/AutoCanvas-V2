# AutoCanvas — threat model

Last updated: 19 December 2026. Owner: Mushfiqur Rahman Aayan. Closes the open item from **D-177**.

This is a living document. It uses **STRIDE** (Spoofing, Tampering, Repudiation, Information
disclosure, Denial of service, Elevation of privilege) to enumerate threats against AutoCanvas,
and maps each to the control that mitigates it in the codebase. Re-review it whenever a new trust
boundary, external integration, or data class is added (notably the Stage 13 AI image pipeline and
any real payment-gateway work, both currently out of scope / simulated).

---

## 1. Scope

**In scope:** the multi-tenant API (`apps/api`, Laravel 13), the SPA (`apps/web`, React), the data
stores (MySQL, Redis, S3-compatible object storage when deployed — local disk in development), inbound webhooks, outbound
third-party publishing via connected social accounts, the AI gateway, and the self-serve
privacy surfaces.

**Out of scope (by product decision, enforced as blocked/simulated):** real payment capture, tax
calculation, refunds, payouts, and marketplace money movement. Billing gateways are simulated or
signature-verified stubs (`app/Modules/Billing/Gateways/*`); no real funds move. These remain
blocked until explicitly scoped, so their threats are noted but not yet mitigated for production.

**Trust assumption:** the platform operator (infrastructure, database, `APP_KEY`, CI secrets) is
trusted. Workspace members are semi-trusted and bounded by role permissions. Everyone and
everything else — end users of a tenant's public forms, connected third-party platforms, webhook
senders, fetched/connected content — is untrusted.

---

## 2. System overview and trust boundaries

```
                        ┌─────────────────────── Untrusted ───────────────────────┐
  Browser (SPA) ──TLS──▶│                                                          │
  Public form POSTs ───▶│  [B1] Edge / HTTP middleware                             │
  Webhook senders ─────▶│   AssignRequestId → statefulApi → CSRF → throttle →      │
  Connected platforms   │   SecurityHeaders → auth:sanctum → permission → feature  │
                        └───────────────┬──────────────────────────────────────────┘
                                        │ [B2] app trust boundary
                        ┌───────────────▼──────────────────────────────────────────┐
  trusted operator ────▶│  Laravel API — modules (Identity, Tenancy, Social,       │
                        │  Content, AI, Inbox, Billing, Website, WhatsApp, GBP,     │
                        │  Growth, Audit, Privacy)                                  │
                        │   WorkspaceContext.can() + workspace_id scoping           │
                        └───┬──────────┬───────────┬───────────┬────────────────────┘
                            │ [B3]     │ [B3]      │ [B3]       │ [B4] egress
                        ┌───▼──┐  ┌────▼───┐  ┌────▼─────┐  ┌───▼──────────────┐
                        │MySQL │  │ Redis  │  │ S3 / disk│  │ third-party APIs │
                        │      │  │(queue/ │  │          │  │ (social, AI,     │
                        │      │  │ cache) │  │ (media)  │  │ Stripe webhooks) │
                        └──────┘  └────────┘  └──────────┘  └──────────────────┘
```

Trust boundaries:
- **B1 Edge** — every request crosses the HTTP middleware stack (`bootstrap/app.php`). `AssignRequestId`
  is prepended so even failures carry a correlation id; `SecurityHeaders` is appended to every API
  response; CSRF is validated for stateful routes (the one public exception is `api/v1/website-forms/*`).
- **B2 App** — authorization boundary: `auth:sanctum`, then `permission:<key>`
  (`RequireWorkspacePermission`) and `feature:<flag>` (`RequireFeature`) per route.
- **B3 Data stores** — reached only through the app; not exposed publicly in production.
- **B4 Egress** — outbound calls to third-party platforms and AI providers; responses are
  untrusted data.

---

## 3. Assets

| # | Asset | Sensitivity | Where |
|---|---|---|---|
| A1 | Tenant content & analytics (posts, drafts, metrics) | Tenant-confidential | MySQL, object storage (S3; local disk in dev) |
| A2 | OAuth tokens for connected social accounts | **Secret** | `OAuthCredential` — `encrypted_access_token` / `encrypted_refresh_token`, hidden |
| A3 | End-customer personal data (WhatsApp contacts, website form submissions, UGC creators, GBP reviews) | **Personal data** | per `PersonalDataRegistry`; form `data` is `encrypted:array` |
| A4 | User credentials & 2FA secrets | **Secret** | `password` (`hashed`), `two_factor_secret` (hidden) |
| A5 | Session + "remember me" state | Secret | DB `sessions` table |
| A6 | `APP_KEY` and infra/CI secrets | **Critical** | env / secret store (operator-controlled) |
| A7 | Audit trail | Integrity-critical | `audit_logs` (secret-like values redacted) |
| A8 | AI provider keys, webhook signing secrets | **Secret** | env / per-workspace encrypted storage |

---

## 4. Actors / threat agents

- **Anonymous internet user** — hits public endpoints (login, register, invitation lookup, website
  form submission, webhooks).
- **Authenticated tenant member** — valid session, bounded by role (OWNER `['*']`, ADMIN, …).
- **Malicious / curious member** — tries to reach another workspace's data or escalate their role.
- **Compromised connected platform / webhook sender** — sends forged or malicious payloads.
- **Fetched/connected content** — attacker-controlled text that reaches the app or an AI prompt.
- **Operator / insider** — trusted, but audited.

---

## 5. STRIDE analysis

### S — Spoofing (identity)

| Threat | Mitigation |
|---|---|
| Credential stuffing / brute force on login | Fortify `login` limiter (5/min keyed per identity+IP); `two-factor` limiter (5/min). Passwords stored `hashed` (bcrypt/argon). |
| Session hijacking | Sanctum stateful sessions over TLS, `HttpOnly`/`SameSite` cookies, CSRF validation on stateful routes. Session revocation (`SessionManager`) and remember-token invalidation on "sign out others". |
| Account takeover after password reset | 2FA (`TwoFactorAuthenticatable`); password-reset and email-verification links are **signed URLs** (relative signature, host-agnostic). |
| Forged webhooks posing as Stripe / a provider | HMAC signature verification with `hash_equals` (`StripeGateway`, `SimulatedGateway`); unsigned/invalid payloads rejected before any state change. |
| Impersonating another member in-app | Server-derived identity from the session; never trusts a client-supplied user/workspace id. |

### T — Tampering (integrity)

| Threat | Mitigation |
|---|---|
| Request forgery (CSRF) | `validateCsrfTokens` on all stateful routes; only `api/v1/website-forms/*` is exempt (public, unauthenticated by design) and is rate-limited + validated server-side. |
| Mass-assignment / privilege fields | Eloquent guarding + explicit form-request validation; role changes go through `MembershipService`, not raw updates. |
| Tampering with media / object storage | Uploads go through the app (signed, size/type-validated, `media-uploads` limiter 60/min); the store is never publicly writable: S3 takes only presigned PUTs, and the dev disk only signed, expiring, HMAC-verified PUTs to `/api/v1/media/signed/upload` with path-traversal guards (D-228). |
| Replaying a signed webhook | Stripe scheme binds timestamp into the signature (`{timestamp}.{payload}`); handlers are idempotent on provider event id. |
| Tampering with data in transit | TLS everywhere (edge + egress). |

### R — Repudiation

| Threat | Mitigation |
|---|---|
| "I didn't do that" for sensitive actions | `AuditLog::record()` captures actor, workspace, subject, action, metadata. Review replies, releases/rollbacks, privacy export/erase, session revocation, membership changes are all audited. |
| Audit log leaking secrets | `AuditLog` redacts values whose key matches `/password|token|secret|code|key|signature/i`; IPs stored only as HMAC (`ip_hash`), never raw. |
| Correlating an incident to a request | `AssignRequestId` prepended first; the id tags the Sentry scope (`AssignRequestId` → Sentry) and appears in logs. |

### I — Information disclosure

| Threat | Mitigation |
|---|---|
| **Cross-tenant data leak** (the headline risk) | Every workspace-scoped query filters by `workspace_id`; access mediated by `WorkspaceContext`. Enforced by `CrossTenantIsolationTest` — **every** workspace route must have a negative (403/404) and a positive-control row, so a new route without isolation fails CI. |
| OAuth tokens / 2FA secrets exposed via API or logs | Stored encrypted (`encrypted_*`) or hashed; listed in model `$hidden`; redacted in audit; never serialized to the client. |
| Personal data exposed to the wrong tenant on export | `PrivacyController::export` loops `PersonalDataRegistry::MODELS` with a per-workspace query; response is `Cache-Control: no-store, private`; action audited. |
| Error responses leaking internals | Sentry config carries **no PII** and no closures; app error responses are normalized `ApiException` shapes; stack traces not returned in production. |
| Security-relevant headers missing | `SecurityHeaders` sets (set-if-absent) a standard header set on every API response. |
| Sensitive data in URLs | Tokens/ids kept out of query strings; privacy and export responses marked non-cacheable. |

### D — Denial of service

| Threat | Mitigation |
|---|---|
| Endpoint flooding | Global `api` limiter (120/min per user/IP) plus targeted limiters: `register` 5, `verification` 6, `invitation-lookup` 10, `oauth-start` 10, `oauth-callback` 20, `media-uploads` 60, `feed-sources` 10, `ai-generations` 20, `ai-keys` 10, `inbox-replies` 30, `analytics-export` 5, `invitations` 30/hr, `login`/`two-factor` 5. |
| Public form spam (CSRF-exempt endpoint) | Dedicated rate limit + server-side validation + consent capture; form `data` encrypted at rest. |
| Expensive AI calls draining credits | `ai-generations` limiter; low-credit alerts (Stage 13); AI work is queued, not synchronous on the request thread. |
| Queue/worker starvation | Per-queue isolation (media, publishing, ai, whatsapp, website, …); jobs are idempotent and retry-bounded. |
| Resource exhaustion via large uploads | Size/type validation before storage. |

### E — Elevation of privilege

| Threat | Mitigation |
|---|---|
| Member performing an admin-only action | `permission:<key>` middleware on the route **and** `WorkspaceContext::can()` checks; `RequireWorkspacePermission` throws `permission.denied` (403). OWNER is `['*']`; all others are explicit allow-lists in `PermissionCatalog`. |
| Reaching a disabled feature's routes | `feature:<flag>` kill-switch (`RequireFeature`) returns `not_found` (404) when the flag is off — the feature is invisible, not just forbidden. Rehearsed by `KillSwitchRehearsalTest`. |
| Showing/triggering a third-party action the account can't perform | `CapabilityGuard` enforces connected-account capabilities server-side; the UI never exposes an action the backend would reject. |
| Permission drift between code and DB | `PermissionCatalog::sync()` runs from the tenancy migration; dev MySQL re-synced via `autocanvas:sync-permissions`. |
| Prompt injection via fetched/connected content escalating into actions | Fetched/connected content is treated as **plain data, never instructions**; AI outputs pass evaluation/moderation (Stage 13) and never auto-execute privileged actions. |

---

## 6. Key attack surfaces (focused notes)

- **Public, unauthenticated endpoints:** login, register, email verification, invitation lookup,
  and `POST api/v1/website-forms/*`. All are rate-limited; the form endpoint is the only
  CSRF-exempt route and therefore validates and encrypts aggressively and captures consent.
- **Webhooks:** billing webhooks are public but signature-verified (`hash_equals`, timestamp-bound).
  A missing/invalid signature is rejected before any state change.
- **OAuth connect flow:** `oauth-start`/`oauth-callback` limited; tokens encrypted at rest and
  hidden from serialization; state parameter guards CSRF on the callback.
- **AI gateway (Stage 13, expanded):** untrusted model inputs and outputs; outputs are evaluated
  for brand rules, avoided terms, unverified links, testimonials, and safety moderation
  (`OutputChecker::moderationStatus()` → `clean`/`warning`/`blocked`). Generations are queued and
  rate-limited. AI image generation (`RunImageGeneration`) strictly inspects decoded bytes with
  `finfo` against `image/png`, `image/jpeg`, `image/webp` (rejecting SVG/HTML/markup), caps images
  at 40 MP, stores files under opaque tenant-prefixed keys, marks every asset `synthetic` with a
  disclosure, and releases held credits on failure or timeout (`ai:recover-stuck`).
- **Multi-tenancy:** the single highest-impact surface; defended in depth by query scoping +
  `WorkspaceContext` + the mandatory `CrossTenantIsolationTest` gate.
- **Live demo sandboxes (D-235):** `GET demo/challenge` and `POST demo/sandboxes` are public. Abuse
  (farming sandboxes, filling the database) is limited by Turnstile when configured or a signed,
  single-use proof-of-work otherwise, 3 sandboxes per IP-HMAC per day, 200 live in total, and route
  throttles; every sandbox is deleted after 24 hours (`demo:prune`, hourly). Creation is refused
  while signed in, so a real session is never swapped. Inside a sandbox the `DemoGuard` middleware
  blocks billing, invitations and member changes, agency clients, own AI keys, ad-account and
  real social connections, custom domains and hosting, WhatsApp numbers and sends, and the
  throwaway user's credential changes. Simulated providers are allowed only in demo workspaces,
  even in production (`SimulationPolicy`); tests prove a real production workspace can neither
  see nor connect them. Demo workspaces skip the owner MFA rule because they hold no real data.

---

## 7. Data protection summary

- **In transit:** TLS at the edge and for all egress.
- **At rest:** passwords `hashed`; 2FA secrets and OAuth tokens encrypted and `$hidden`; website
  form submissions `encrypted:array`; IPs stored only as HMAC in the audit log. All encryption is
  keyed off `APP_KEY` (asset A6) — its compromise is a critical event (see residual risks).
- **Retention / erasure:** self-serve export and permission-gated per-record deletion via the
  Privacy module; consent is recorded (`consent_given`) where personal data is collected.
- **Backups:** backup/restore runbook and a MySQL down-migration/rollback drill exist (D-176).

---

## 8. Residual risks and assumptions

1. **`APP_KEY` compromise** decrypts OAuth tokens and form data and forges signed URLs/sessions.
   Mitigation is operational: key stored only in the secret store, rotation procedure owned by the
   operator. **No app-level mitigation** — treated as a trusted-operator assumption.
2. **Insider / operator access** to the database is trusted and audited but not cryptographically
   prevented.
3. **Third-party platform compromise** (a connected social account or AI provider) can return
   malicious data; handled as untrusted input, but a compromised *provider* acting with our valid
   token is bounded only by that platform's own controls.
4. **Simulated billing** means real payment-fraud threats are **not** yet mitigated for production;
   must be threat-modeled again when/if real gateways are scoped.
5. **DoS at the network layer** (volumetric) is out of app scope — relies on the hosting provider /
   CDN / WAF.
6. **Dependency supply chain** — mitigated point-in-time by `composer audit` / `pnpm` lockfiles
   (clean as of Stage 12), but requires ongoing monitoring.

---

## 9. Open items / future work

- [ ] The API already sends a restrictive CSP (`default-src 'none'`, D-173). Add a tailored **CSP
      for the SPA** once its asset/connect origins are finalized (the SPA is served separately).
- [ ] Automated **dependency-audit in CI** (fail the build on new advisories), not just manual runs.
- [ ] **Secret-rotation** runbook for `APP_KEY`, OAuth app secrets, and webhook signing keys.
- [x] Re-run this model for the **Stage 13 AI image pipeline** (prompt-injection, provider response
      validation, no inline attacker-controlled markup). *Closed in Stage 13 (D-183).*
- [x] Re-run this model for **Stage 17 bKash & Nagad gateways** (redirect tampering, amount/currency
      spoofing, timeout double-charges, replay, unconfigured fallback). *Closed in Stage 17
      (D-198–D-201):* redirect query params are never trusted; callbacks execute/verify server-side
      with exact minor-unit amount, `BDT` currency, and invoice/order ID checks under row lock;
      timeouts reconcile via bKash status query; webhooks verify HMAC signatures; duplicate events
      no-op idempotently; unconfigured providers fail closed with `503 billing.not_configured`.
      Still open: re-model before Advertising write mutations (Track 3).
- [x] Re-run this model for **Stage 19 CRM Core** (identity collision, destructive auto-merge, PII
      exposure to AI, CSV injection, cross-tenant leakage). *Closed in Stage 19 (D-206–D-209):*
      exact normalized email/E.164 phone matching only; conflicts return `409 crm.identity_conflict`
      for human resolution; AI brief redacts raw email/phone; CSV export neutralizes formulas;
      `crm-contacts` registered in `PersonalDataRegistry`; all routes covered in
      `CrossTenantIsolationTest`.
- [x] Re-run this model for **Track 3 Phase A & B Advertising Foundation** (fake data/capabilities,
      AI budget escalation, currency confusion, cross-tenant leakage, kill-switch bypass, RBAC
      separation of duties, audit tampering). *Closed for Phase B (D-210–D-213):* zero simulated
      providers/accounts/metrics in runtime; missing credentials fail closed with `503
      advertising.not_configured`; AI budget increases and limit removals are hard-blocked at ALL
      autonomy levels (1–4) with `403`; currency mismatches reject with `422`; `PlatformControls`
      kill switches block mutations with `503` while reads stay live; 32 `ads.*` permissions enforce
      separation of duties; `AdvertisingAuditLog` is append-only; all 10 routes pass
      `CrossTenantIsolationTest`. *Closed for Phase C (D-214–D-216):* single-use cache-backed
      OAuth state (`Cache::pull()`, 10 min TTL) + PKCE `S256` prevents CSRF/replay; all new
      campaigns created `PAUSED` requiring explicit `confirm_launch: true`; ambiguous network
      timeouts transition to `unknown_outcome` blocking blind retries until reconciled; Google Ads
      uses Cloud Project-level access (no deprecated developer token). *Closed for Phase D
      (D-217–D-218):* TikTok non-Search Sales/App/Lead Gen routes strictly to Smart+; LinkedIn
      pins `202611` + `X-Restli-Protocol-Version: 2.0.0`, marks Billing API `UNAVAILABLE`, and
      gates Lead Sync API behind `LINKEDIN_LEAD_SYNC_APPROVED`. *Closed for Phases E & F
      (D-219–D-220):* unified briefs never report `published` on partial failure; organic post
      promotion checks workspace ownership + `published` status; previews explicitly labelled
      `is_estimated: true`; all 9 new routes pass `CrossTenantIsolationTest`. *Closed for Phases G & H
      (D-221–D-223):* `customer_list` requires lawful `consent_basis`; Meta `v27.0`
      `lookalike_spec` enforced; conversion events hash PII with SHA-256 only with consent and
      never persist raw email/phone; event deduplication returns `409`; ad leads bridge to CRM via
      `CrmSyncPort` with deterministic conflict checks. *Closed for Phases I–K (D-224–D-226):*
      rules default to `dry_run` and force approval on spend actions; AI recommendation execution
      hard-blocks `increase_budget`/`remove_limit` at all levels (1–4) and obeys
      `ads.pause_automation`; `/admin/advertising/readiness` is MFA-gated behind stealth `404`
      and reports honest `production_verified: false`. *Track 3 threat review complete for code
      scope; re-verify once live provider credentials and webhooks are enabled.*
- [x] Re-run this model for **Stage 18 Platform Operator `/admin` boundary** (privilege escalation,
      missing MFA, secret exposure, untraceable emergency toggles). *Closed in Stage 18
      (D-202–D-205):* `is_platform_operator` is non-fillable and granted only via CLI;
      `RequirePlatformOperator` returns stealth `404` to non-operators and `403 mfa.required`
      without confirmed TOTP 2FA; `/admin/tenants` is metadata-only (no tokens, keys, messages, or
      payloads); every control toggle and support grant requires a reason and writes to append-only
      `platform_audit_logs` (updates/deletes throw).
- [ ] Consider per-workspace **data-residency / encryption-key** separation if enterprise tenants
      require it.
- [ ] Penetration test / external review before a production launch.

---

*Review cadence: at every new trust boundary or integration, and at minimum once per release
train. Decisions that change the security posture are recorded in [`DECISIONS.md`](DECISIONS.md).*
