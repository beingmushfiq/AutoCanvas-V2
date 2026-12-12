# Core User Flows & State Transitions

This document supplements `Design.md`, `docs/ARCHITECTURE.md` and the PRD. Use it to keep frontend behavior, API policies and backend state machines aligned.

## 1. First-run onboarding

`Sign up → verify email → enable MFA (when required) → create/select personal workspace → create organization (optional) → create first brand → add brand facts/voice/assets → connect social account or skip → choose autonomy mode (Assistant default) → open Unified Feed.`

Rules:
- Do not force a social connection before a user can explore the product.
- Make permissions/scopes understandable before OAuth consent.
- AI-extracted brand facts remain unverified until the user accepts them.
- Show demo/sample data only when explicitly labeled.

## 2. Connect a social account

`Select provider → explain available capabilities/scopes → OAuth state/PKCE → callback validation → exchange token → fetch account identity → encrypt credential → fetch granted scopes → discover capabilities → persist connection → initial sync → show status.`

Failure states include user cancellation, invalid state, denied scope, unsupported account type, provider rate limit, token exchange failure and provider outage. Provide safe retry/reconnect actions.

## 3. Discovery and feed

`Authorized source sync → normalize item → deduplicate → attach source provenance → classify topic/language/format → compute ranking signals → apply user filters → render feed.`

Optional explanation is requested only after the user selects “Why am I seeing this?”. Return the major ranking factors and source freshness; do not reveal sensitive ranking features or claim certainty beyond available evidence.

## 4. Content production

`Research → Idea → Strategy → Script/Copy → Creative → Review → Approval → Scheduling → Publishing.`

Every stage can be edited, versioned or skipped when appropriate. Each destination variant has its own validation, media constraints and capability status. Material edits after approval return the item to review.

## 5. Approval

`Draft submitted → approver assigned → notification → approve/reject/request changes → record approver, version hash and timestamp.`

Approval is bound to the exact content version and target destinations. If content, destination, schedule or attached media changes materially, prior approval is invalidated.

## 6. Publishing

`Schedule due → load current tenant/account/brand state → check entitlement → check policy and capability → reserve idempotency key → submit to connector → persist external result → reconcile webhook/poll → notify user.`

States: `draft`, `in_review`, `changes_requested`, `approved`, `scheduled`, `publishing`, `published`, `publish_failed`, `publish_unknown`, `cancelled`, `blocked`.

Never infer published state from an outbound HTTP request alone. Unknown outcomes must be reconciled before retry.

## 7. AI job and billing

`User request → authorization → policy/moderation → provider capability → billing route selection → estimate/reserve → enqueue → execute → validate output → reconcile usage → return output → record provenance.`

For BYOK, show that provider charges are direct and separate. Do not silently fall back to managed AI if the BYOK provider fails.

## 8. Autonomy workflow

`Trigger → load workflow version → validate scope → evaluate conditions → plan steps → evaluate policy → execute allowed step → checkpoint → request approval or continue → audit outcome.`

Stop on missing permission, missing capability, budget/frequency cap, revoked account, materially changed content, ambiguous side effect, policy violation or emergency stop.

## 9. Account disconnect and deletion

`Owner requests disconnect → confirm impact → revoke local credential → stop dependent jobs → delete/revoke provider token if supported → mark connection disconnected → retain minimal audit record.`

Tenant deletion requires confirmation, export option and a documented grace/retention process. Deletion cascades across relational data, object storage, caches, indexes and external provider data where supported/required.

## 10. Local Presence and review management

`Start GBP access readiness → connect only through an approved path → select verified locations → inspect current capabilities/policy status → draft profile/post changes → present exact diff → receive specific express consent → execute only if authorized → reconcile provider result`.

For reviews: `review event/list sync → deduplicate → classify → draft response → approve → express send consent → reply via approved API → re-read moderation state → notify`. If API access or policy is unresolved, the flow stops at draft/manual handoff.

## 11. WhatsApp automation

`Connect WABA/phone → configure webhook → import approved templates → capture and verify opt-in evidence → build flow → preview eligible recipients → launch → process inbound/status webhooks → suppress opt-outs → hand off to human where needed`.

## 12. Website development

`Client brief → site plan/sitemap → theme and page blocks → content/assets → responsive and accessibility review → SEO/security checks → stakeholder approval → verified domain → immutable deployment → monitoring/rollback`.

## 13. UGC campaign

`Create brief/budget → invite or shortlist creators → agreement and rights → script/shot list → submission → review/revisions → rights validation → approval/payment milestone → approved asset distribution → license-expiry monitoring`.

## 14. Social automation

`Choose recipe/trigger → choose brands/accounts → define allowlisted actions → set consent/approval/caps/quiet hours → dry run → activate → policy evaluation per event → execute/hand off → inspect run history → pause/stop as needed`.
