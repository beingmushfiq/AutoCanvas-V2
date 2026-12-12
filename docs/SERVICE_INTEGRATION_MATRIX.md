# Growth Services Integration Matrix & Delivery Gates

This document integrates the new services into AutoCanvas' product and engineering architecture. Read it with the service-specific specs.

| Service domain | External dependency | Core objects | Automation posture | Launch gate |
|---|---|---|---|---|
| Google Business Profile Management | Google Business Profile APIs | accounts, locations, profile updates, posts, media | manual/consent-first until written policy path is confirmed; Autopilot disabled | API approval, Google third-party policy interpretation, verified location, scopes |
| Google Review Management | Business Profile Reviews API `v1alpha` | reviews, replies, summaries, moderation events | AI drafts; owner approval and express send consent by default | same GBP access gates; verified locations; alpha API monitoring |
| WhatsApp Automation | WhatsApp Business Platform / Cloud API | WABA, phone number, contacts, conversations, templates, messages, flows | Assistant/Copilot/Autopilot only inside consent, template, window, quality and budget rules | Meta app review, permissions, phone/WABA onboarding, templates, consent process |
| Website Development | hosting/deployment provider, DNS, optional analytics/search services | website project, pages, revisions, domains, deployments, forms | build/review/publish workflow with approval and rollback | hosting decision, tenant build isolation, domain verification, security/privacy checks |
| UGC Content Creation | creator agreements, rights, storage, optional payouts/marketplace | creator, campaign, brief, deliverable, release, rights grant, payout | AI assists; creator and brand approvals for rights-bearing deliverables | rights model, contract templates, disclosure rules, payout legal review |
| Social Media Automation | existing social connectors + automation engine | trigger, workflow version, run, step, action, policy decision | configurable modes, capability-gated and bounded | connector permission, user consent, rate limits, anti-spam and platform policy review |

## Integration principles

1. Reuse the existing provider adapter and capability registry; do not create a separate OAuth or secrets store per new module.
2. Keep each service's external side effects behind an application service and policy evaluator.
3. Webhooks must be authenticated, replay-safe, deduplicated and observable.
4. Maintain per-provider API versions and a dated verification record.
5. Do not infer that a public URL or visible web page grants permission to fetch, store, transform or republish its content.
6. Store source/rights/consent evidence in the domain record so downstream AI, scheduling, ads and websites can enforce restrictions.

## Recommended delivery order

- **Foundation:** common tenant/brand, asset, OAuth/secret, notification, billing, audit, workflow and capability systems.
- **Social automation:** complete the existing publishing and inbox flows first, then add safe automation templates.
- **WhatsApp:** deliver consent model, WABA setup, template status, webhook event handling and human-assigned inbox before outbound automation.
- **Local Presence:** begin API access application and policy consultation immediately; build a fixture-backed adapter and UI states while approval is pending. Reviews follow the `v1alpha` adapter boundary.
- **Website Studio:** start with brief, sitemap, page blocks, CMS, preview and static deployment adapter; add custom code only after sandbox isolation is proven.
- **UGC:** start with invited creators, briefs, submissions, rights and approval; defer open marketplace and escrow/payouts.

## Shared service-level requirements

- Every external side effect has idempotency, actor, authorization, consent, policy decision, request/result IDs and reconciliation status.
- Every asset carries owner, source, usage rights, disclosure, expiry, transformation lineage and allowed channels.
- The same organization/brand selector applies consistently across social accounts, Google locations, WhatsApp numbers, websites and UGC campaigns.
- Cross-service workflows may reference objects by ID/event but may not bypass module permissions.
