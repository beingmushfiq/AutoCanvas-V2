# Automation & Autonomy Specification

## 1. Modes

Autonomy is scoped by organization/workspace, brand, social account, workflow and action. A single global mode must not silently grant permission everywhere.

| Mode | AI behavior | External side effects |
|---|---|---|
| Assistant | researches, recommends, drafts and explains | user initiates each consequential action |
| Copilot | executes delegated preparation and routine steps | approval required by policy for publishing, spend, moderation or other guarded actions |
| Autopilot | runs approved workflows inside guardrails | may execute only explicitly allowlisted actions within budgets, limits and scopes |

Default is Assistant. Enabling Copilot or Autopilot requires workspace owner/admin permission and explicit policy review.

## 2. Workflow model

A workflow consists of trigger (schedule, trend, feed item, metric threshold, publish event, inbox event or manual run), conditions (brand, platform, language, score, content class, campaign date, budget and policy checks), actions (research, draft, generate variant, assign task, request approval, schedule, publish, notify, report), guardrails, failure handling and version/owner.

## 3. Non-negotiable hard stops

Autopilot must stop or request approval when:
- action exceeds spend/credit limit;
- daily/weekly post or campaign cap is reached;
- destination is not allowlisted or capability is missing;
- content is materially edited after approval;
- source rights or factual confidence are insufficient;
- prohibited topic/claim or policy rule is triggered;
- authorization is revoked or uncertain;
- action is high-risk, irreversible or outside allowlist;
- duplicate/ambiguous publish outcome exists;
- user/admin paused workflow or emergency kill switch is active.

No workflow may change its own permissions, increase its budget, weaken guardrails or authorize a new destination.

## 4. Approval policy

Approval is configurable by action and risk. Suggested defaults:
- new brand, strategy, claim or campaign: human approval;
- first post to newly connected account: human approval;
- ordinary draft creation: no approval;
- public publishing: approval required until owner explicitly enables allowlist rule;
- replies to public comments: approval required by default;
- direct messages, moderation, paid spend and destructive actions: human approval unless separately reviewed and explicitly enabled;
- changes to automation rules: owner/admin approval.

## 5. Execution engine

Use persisted run state machine and step ledger. Each step has input references, idempotency key, policy evaluation, output reference, usage and timestamps. Workers claim steps with a lease/lock. Every side effect is authorized again at execution time.

The workflow editor is a visual representation of validated JSON. Server validates node types, edge compatibility, cycles/loop limits, allowed tools and budgets. Never execute arbitrary user-provided code.

## 6. Governance UI

Display active autonomy mode, authorized brands/accounts, permitted actions, approval rules, daily/weekly limits and current usage, next run, last runs, pause/disable and emergency stop. Maintain append-only audit evidence of trigger, policy decisions, AI generation, approver, action, external result and cost.

## 7. Service-specific action policies

- **Google Business Profile:** Autopilot disabled until written Google policy interpretation and compliant access architecture are approved. Require direct user initiation and specific express consent for any supported change or reply.
- **Google Reviews:** AI draft → review/approval → express send consent → connector action → moderation-state re-read. No automatic reply to new reviews by default.
- **WhatsApp:** verify opt-in and current purpose before each message; check opt-out suppression, template approval/category, current provider window/limits/quality and cost; provide human handoff.
- **Website:** deployment requires project permission, domain verification, release checks and rollback plan. Autopilot may open a preview or prepare a release, but publishing must respect tenant's explicit release policy.
- **UGC:** distribution requires valid asset rights for the exact target channel, territory, duration, paid usage and edit rights. Expired or revoked rights hard-stop the workflow.
- **Social:** ban spam, fake engagement, platform manipulation and unsolicited mass DMs; use rate caps, duplicate checks and escalation paths.
