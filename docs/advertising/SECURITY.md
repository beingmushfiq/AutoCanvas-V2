# Advertising Security Model

Extends [`docs/THREAT_MODEL.md`](../THREAT_MODEL.md) for the Advertising trust boundary.

## Controls Enforced

- **OAuth & PKCE:** Cryptographically random state stored as SHA-256 hash, single-use, bound to user/workspace/provider; PKCE S256 where supported.
- **Secret Storage:** Provider access/refresh tokens encrypted via `SecretVault` (AES-256-GCM locally, KMS in production) with key versioning; never returned in API responses or stored in `localStorage`.
- **Webhook Verification:** HMAC-SHA256 / provider signature verification before processing any inbound event.
- **Tenant Isolation:** Every table includes `workspace_id`; every route declares `permission:ads.*` and is tested in `CrossTenantIsolationTest` with positive controls.
- **No Arbitrary AI Payloads:** AI recommendations never send raw provider JSON payloads — every mutation routes through typed services, `AdvertisingCapabilityGuard`, and `FinancialGuardrailsService`.
- **Emergency Kill Switches:** `/admin` controls (`ads.read_only`, `ads.pause_mutations`, `ads.pause_new_campaigns`, `ads.pause_launches`, `ads.pause_budget_increases`, `ads.pause_automation`, `ads.pause_sync`) halt risky operations immediately without stopping read-only diagnostics.
- **Auditability:** Append-only `advertising_audit_logs` (updates/deletes throw `LogicException`), HMAC IP hashing, request correlation ID, secret redaction.
- **Untrusted Data:** Provider responses, ad comments, and lead payloads are stored and rendered strictly as plain text — never instructions.
