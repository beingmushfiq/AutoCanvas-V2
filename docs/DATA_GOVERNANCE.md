# Data Governance & Retention Map

This is the starting data inventory. Product, engineering, privacy and legal owners must validate the lawful basis, retention period and deletion semantics for each market and provider before production use.

## 1. Data categories

| Category | Examples | Sensitivity | Main controls |
|---|---|---|---|
| Identity | email, name, MFA/session metadata | Personal | access control, encryption in transit, retention/deletion |
| Tenant configuration | organizations, roles, settings | Confidential | tenant scoping, audit trail |
| Brand knowledge | public website extracts, strategy, assets | Customer confidential | approval/versioning, source provenance, export/delete |
| OAuth credentials | access/refresh tokens, scopes | Secret | KMS encryption, no logs, rotation, revocation |
| Social public data | posts, profile metadata, public metrics | Provider-restricted / contextual | permitted collection, source attribution, provider retention rules |
| Private social data | inbox messages, comments/DMs, moderation records | High sensitivity | explicit feature enablement, narrow permissions, short retention, AI opt-in controls |
| User content | drafts, posts, campaign assets | Customer confidential | tenant isolation, versioning, rights metadata |
| Media | uploads, generated images/videos/audio | Customer confidential / possible personal data | private storage, access checks, malware/media processing controls |
| AI job data | prompts, context refs, outputs, provider usage | Confidential; may contain personal data | minimization, provider disclosure, configurable retention, BYOK/managed route metadata |
| Analytics | account/content performance, audience insights | Confidential / may be personal | aggregation, provenance, role controls, retention |
| Billing | subscription, invoice, usage ledger, payment reference | Financial | immutable ledger, restricted access, statutory retention |
| Security/audit | logins, roles, publishing approvals, support access | Sensitive | append-only, restricted access, defined retention |

## 2. Collection boundaries

- Collect only fields needed for the feature and supported by provider permissions.
- Do not infer sensitive traits from public posts for ranking, targeting or brand profiling.
- Keep connected-account access separate from user-uploaded source material.
- Treat imported websites/files and social content as untrusted input.
- Keep private inbox content out of AI processing until workspace admins explicitly enable the feature and disclosures are accepted.

## 3. Retention policy model

Do not hard-code one universal retention duration. Configure policy by data class, provider requirement, plan and jurisdiction. A retention rule contains data class, period/event trigger, region, legal basis/reference, deletion action, exception/hold status, owner and last-reviewed date.

Required classes to configure:
- OAuth credential lifecycle and revocation;
- cached social content and raw provider responses;
- inbox messages and attachments;
- AI prompts, intermediate context, output and evaluation traces;
- uploaded and generated media/renditions;
- feed/search indexes and ranking features;
- analytics observations/aggregates;
- audit/security logs;
- invoices, payments and accounting records;
- backups and disaster-recovery copies.

## 4. Data-subject and customer workflows

Provide request intake and tracked jobs for access/export, correction, deletion and restriction where applicable. Export must respect workspace membership and ownership. Deletion must propagate to primary DB, object storage, caches, indexes, analytics, AI records and relevant subprocessors, except data required to retain under a documented legal obligation or hold.

## 5. Data residency and transfers

Record hosting region, storage region, provider processing regions, subprocessors and transfer mechanism for each integration. A customer-facing data residency claim must match actual system and provider behavior. Do not claim a tenant is region-locked if shared AI, media or telemetry providers process data elsewhere.

## 6. Review cadence

Review this inventory quarterly and whenever a new provider, data class, private message workflow, AI model, analytics feature or target market is introduced.

## 7. New service data classes

| Category | Examples | Main controls |
|---|---|---|
| Local presence | Google location/profile/review/post responses | source ID, provider-specific retention, verified-location state, 30-day max where limited temporary caching is allowed, deletion/disassociation |
| WhatsApp | phone number, consent, message body, template, delivery status | purpose-specific opt-in and suppression; encryption; restricted inbox access; retention/DSR workflows |
| Website | domains, page revisions, form submissions, deployment/build logs | tenant isolation, consent data, domain ownership, secure build artifacts, form PII minimization |
| UGC | creator profile, contracts, likeness releases, deliverables, rights grants, payout references | least privilege, encrypted contract storage, rights provenance/expiry, payment evidence |
| Social automation | trigger payloads, workflow runs, action logs, recipient state | minimized payload, no executable prompt injection, per-action policy decision, bounded audit retention |

Google Business Profile API content must follow its specific storage rules; do not use the general AutoCanvas retention policy to extend a provider's shorter limit. Website form and WhatsApp data may include personal data and must be covered by lawful-basis, access, export, deletion and residency analysis.
