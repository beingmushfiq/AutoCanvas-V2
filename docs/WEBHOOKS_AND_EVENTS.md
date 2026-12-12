# Webhooks, Domain Events & Asynchronous Processing

## 1. Principles

- Treat external webhook delivery as at-least-once and potentially out of order.
- Verify signature and timestamp before trusting payload.
- Deduplicate using provider event ID or a stable fingerprint within a documented window.
- Persist a minimal receipt record before asynchronous processing.
- Use transactional outbox for internal events that must be emitted after a DB commit.
- Queue payload references, not large raw payloads or secrets.

## 2. Inbound webhook pipeline

`Receive → size/time limit → verify provider signature → validate timestamp/replay → persist receipt → deduplicate → acknowledge quickly → enqueue processor → normalize event → update domain state → emit internal event → record result.`

Failed processing goes to bounded retry and then dead-letter/manual review. Invalid signatures are rejected and counted; they must not expose detailed verification internals.

## 3. Internal event envelope

Recommended fields: `event_id`, `event_type`, `occurred_at`, `recorded_at`, `tenant_id`, `actor_id` (nullable/system), `aggregate_type`, `aggregate_id`, `aggregate_version`, `correlation_id`, `causation_id`, `schema_version`, `payload`.

Do not place secrets or unnecessary personal content in the event envelope. Events are internal integration contracts and must be versioned.

## 4. Important event families

- Identity: `member.invited`, `member.role_changed`, `member.revoked`.
- Brand: `brand.created`, `brand.profile_approved`, `brand.profile_updated`.
- Connector: `social_account.connected`, `social_account.capabilities_refreshed`, `social_account.revoked`.
- Content: `content.created`, `content.version_changed`, `content.approved`, `content.rejected`.
- Publishing: `publish.scheduled`, `publish.started`, `publish.accepted`, `publish.failed`, `publish.unknown`, `publish.reconciled`.
- AI: `ai.job_requested`, `ai.job_completed`, `ai.usage_reconciled`, `ai.policy_blocked`.
- Automation: `automation.run_started`, `automation.approval_requested`, `automation.step_blocked`, `automation.run_completed`.
- Billing: `usage.reserved`, `usage.reconciled`, `subscription.changed`, `payment.failed`.

## 5. Retry and idempotency

- Define retryable vs permanent error classes per provider.
- Use exponential backoff with jitter and respect `Retry-After`.
- Do not retry non-idempotent external actions unless provider idempotency or reconciliation ensures duplicate safety.
- Use unique constraints for webhook event IDs and job idempotency keys.
- Ensure a worker crash after remote success can be recovered by reconciliation.

## 6. Event schema changes

Version event schemas. Add optional fields before requiring them. Consumers must ignore unknown fields. For breaking changes, publish a new event version and support a migration window.


## 7. Growth-service event families

- Local Presence: `business_location.connected`, `business_location.sync_completed`, `business_profile.change_requested`, `business_profile.change_submitted`, `business_profile.change_blocked`, `business_review.received`, `business_review.reply_submitted`, `business_review.reply_moderation_changed`.
- WhatsApp: `whatsapp.message.received`, `whatsapp.message.status_changed`, `whatsapp.template.status_changed`, `whatsapp.consent.granted`, `whatsapp.consent.withdrawn`, `whatsapp.contact.suppressed`, `whatsapp.flow.handed_off`, `whatsapp.quality.changed`.
- Website: `website.project.created`, `website.page.revised`, `website.domain.verified`, `website.deployment.started`, `website.deployment.succeeded`, `website.deployment.failed`, `website.deployment.rolled_back`, `website.form.submitted`.
- UGC: `ugc.campaign.created`, `ugc.creator.invited`, `ugc.deliverable.submitted`, `ugc.deliverable.revision_requested`, `ugc.deliverable.approved`, `ugc.rights.expiring`, `ugc.rights.expired`, `ugc.payout.status_changed`.
- Social automation: `social_automation.policy_blocked`, `social_automation.action_executed`, `social_automation.workflow_paused`, `social_automation.kill_switch_activated`.

Provider webhooks must be verified with the provider-specific signature scheme before generating these internal events. Never place full message bodies, access tokens, creator contracts or raw PII in the shared event envelope; store protected records separately and reference their IDs.
