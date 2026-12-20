# Advertising Architecture

AutoCanvas Advertising Management is integrated as a first-class module (`apps/api/app/Modules/Advertising/`) inside the existing Laravel 13 modular monolith and React 19 SPA (`/advertising`). It does **not** run a separate database, auth stack, AI gateway, or ad wallet.

## Core Design Principles

1. **Zero Simulation in Production or Runtime UI:** Only real official API integrations are supported. Unapproved or unconfigured providers surface honest `awaiting_credentials` or `awaiting_approval` states. Automated tests use HTTP-level contract fixtures (`Http::fake()`).
2. **No Ad Wallet:** Customers connect their own Meta, Google, TikTok, and LinkedIn advertiser accounts and are billed directly by those platforms. AutoCanvas bills only for SaaS subscriptions via Stripe, bKash, and Nagad.
3. **Native Fidelity + Unified Planning:** Both a unified cross-platform brief builder and four dedicated native platform workspaces are supported without collapsing distinct hierarchies (e.g., LinkedIn Campaign Groups, Google Performance Max Asset Groups).
4. **Workspace Hard Isolation:** Every table carries `workspace_id`; all routes enforce `permission:ads.*` and appear in `CrossTenantIsolationTest`. Optional brand scoping reuses `membership_brand_scopes`.
5. **Kill-Switch Ready:** All mutating operations consult `PlatformControls` (`ads.read_only`, `ads.pause_mutations`, `ads.pause_new_campaigns`, `ads.pause_launches`, `ads.pause_budget_increases`, `ads.pause_automation`, `ads.pause_sync`) managed in `/admin`.

## Service Layer Components

- `AdvertisingProviderRegistry` — Versioned registry of official provider descriptors & adapters.
- `AdvertisingCapabilityGuard` — Checks both subscription entitlements (`Entitlements`) and live provider/account capability states plus `PlatformControls` kill switches.
- `FinancialGuardrailsService` — Hierarchical policy resolver (`organization → workspace → brand → account → campaign`), defaults to AI Autonomy Level 1, and hard-blocks AI budget increases at all levels.
- `AdvertisingAudit` — Append-only `advertising_audit_logs` writer with secret redaction and HMAC IP hashing.
- Future phases plug directly into `AdvertisingProviderAdapter`, `CrmSyncPort`, existing `Automation` engine, `AiGateway`, and `MediaStorage`.

## Reuse Map

| Existing Module | How Advertising Reuses It |
|---|---|
| `Tenancy` / `PermissionCatalog` | `workspace_id` boundary, custom roles, brand scopes, `ads.*` keys |
| `Billing` / `Entitlements` | `ad_accounts`, `active_ad_campaigns`, `ad_automation_rules`, `ad_ai_optimization`, `ad_history_days` |
| `SocialConnections` / `SecretVault` | AES-256-GCM / KMS token encryption, key versioning, OAuth state/PKCE patterns |
| `PlatformAdmin` / `PlatformControls` | Global kill switches & `/admin` operator controls |
| `Crm` / `CrmSyncPort` | Closed-loop lead ingestion and deal attribution |
| `Ai` / `CreditLedger` | Centralized AI Gateway routing, prompts, and credit accounting |
