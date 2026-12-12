# Social Media Automation

**Product domain:** policy-aware social publishing and engagement automation across connected social accounts.

## 1. Outcomes

Automate repetitive, high-confidence brand operations while preserving platform rules, recipient expectations, brand safety and human control. This module extends the generic workflow engine with social-specific triggers, actions, templates and safeguards.

## 2. Automation library

- Publishing: schedule from approved queue, publish platform variants, adapt time by audience timezone, detect failed posts and retry only after reconciliation.
- Content operations: create draft from brief, repurpose approved long-form material, prepare captions/subtitles, translate, generate variants and request approval.
- Evergreen: recycle selected content only when rights, accuracy, freshness and platform rules permit; require duplicate/cooldown checks and user-defined expiry.
- Listening: monitor supported mentions, comments, hashtags, keywords and competitor/public signals where API/source permits; classify and route to inbox.
- Community: draft/recommend replies, route questions, assign owners, send saved replies and auto-respond only when capability, consent, policy, confidence threshold and tenant settings allow.
- Reporting: daily/weekly digest, anomaly alert, campaign recap and suggested next action.
- Account health: token expiry, capability changes, quality warnings, publishing failures and API quota notifications.

## 3. Trigger catalogue

`post.created`, `post.approved`, `post.scheduled`, `post.published`, `post.failed`, `comment.received`, `mention.received`, `message.received`, `keyword.detected`, `trend.detected`, `account.capability_changed`, `token.expiring`, `analytics.threshold_crossed`, `campaign.started`, `campaign.ended`, `rights.expiring`.

Only expose triggers from verified sources/connectors. Event payloads are untrusted input and cannot carry executable instructions.

## 4. Action catalogue

`create_draft`, `adapt_content`, `generate_asset`, `request_approval`, `schedule_post`, `publish_post`, `assign_inbox_item`, `draft_reply`, `send_reply`, `send_message`, `notify_user`, `create_report`, `pause_workflow`, `open_provider_url`.

Actions are individually capability-gated. High-risk external actions need explicit user consent and may require human approval independent of overall Autopilot setting. Never support fake engagement, bought followers, automated follow/unfollow, spam comments, unsolicited bulk DMs, engagement pods or platform manipulation.

## 5. Social automation policy evaluator

Evaluate, in order:
1. Tenant membership and role.
2. Brand/account scope and connected-account status.
3. Current connector capability and app review status.
4. Content rights, approved brand facts and platform validation.
5. Recipient consent/opt-out where a message is sent.
6. Automation mode, action allowlist and approval rule.
7. Frequency caps, quiet hours, cooldown and duplicate detection.
8. AI confidence/risk threshold and escalation policy.
9. Usage/financial budget and emergency stop.
10. Idempotency and audit event.

A workflow never grants itself broader capabilities or permissions than its creator had at activation time.

## 6. UX screens

Automation library; visual workflow builder; trigger/action catalogue; brand/account scope selector; policy/approval settings; dry-run preview; execution timeline; failure center; automation analytics; emergency stop.

## 7. Acceptance criteria

- Every external action is blocked when the connected account does not currently support it.
- AI-generated reply is a draft until the configured approval and send conditions are satisfied.
- Duplicate/out-of-order events cannot cause duplicate external side effects.
- Users can pause one workflow, one brand/account scope or all outbound automations instantly.
- All runs expose trigger, workflow version, policy decision, actor, step outcomes, provider IDs and costs without leaking secrets.
- Quiet hours, daily caps, cooldowns, per-recipient limits and opt-outs are enforced server-side.
- A failed/ambiguous publication is reconciled before retry.
