# Advertising Lead Management & CRM Bridge

Eligible advertising leads connect into both the **Unified Inbox** and the canonical **AI-Native CRM Core** (`CrmSyncPort`).

## Provider Access Rules

- **Meta Lead Ads:** Requires `leads_retrieval` app review and Page access.
- **TikTok Lead Generation:** Requires Marketing API lead scope + advertiser authorization.
- **LinkedIn Lead Sync:** Requires **separate Lead Sync API approval** (`r_marketing_leadgen_automation`). Advertising API access alone does **not** grant lead responses.

## Pipeline & Data Flow

1. Verified webhook or poll retrieves raw lead response.
2. Duplicate suppression checks `(workspace_id, provider, external_lead_id)`.
3. Signal is forwarded to `CrmSyncPort::upsertFromSignal()` with exact deterministic matching (normalized email / E.164 phone) and campaign attribution metadata.
4. Ambiguous matches trigger `409 crm.identity_conflict` for human resolution — zero destructive auto-merges.
5. Lead statuses: `New → Contacted → Qualified → Unqualified → Converted → Lost → Archived`.

No fabricated lead records are ever displayed. Unapproved providers display *"Awaiting Lead Sync authorization"*.
