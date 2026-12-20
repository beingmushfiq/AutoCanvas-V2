# Advertising API Contracts

All tenant-scoped advertising APIs follow AutoCanvas conventions under `/api/v1/workspaces/{workspaceId}/advertising/*` (source of truth: `contracts/openapi.yaml`).

## Phase B Foundation Endpoints

- `GET /advertising/providers` (`permission:ads.view`) — Provider registry & honest readiness states.
- `GET /advertising/accounts` (`permission:ads.accounts.view`) — Connected advertiser accounts.
- `POST /advertising/accounts/connect` (`permission:ads.accounts.connect`) — Enforces `Entitlements::ensure('ad_accounts')`, kill switches, and provider credentials (`503 advertising.not_configured` if absent).
- `GET /advertising/accounts/{accountId}` (`permission:ads.accounts.view`) — Account detail & health.
- `DELETE /advertising/accounts/{accountId}` (`permission:ads.accounts.disconnect`) — Disconnect account & revoke stored credentials.
- `GET /advertising/accounts/{accountId}/capabilities` (`permission:ads.accounts.view`) — Per-account capability registry rows.
- `GET /advertising/guardrails` (`permission:ads.budgets.view`) — Hierarchical financial guardrails & AI autonomy policies.
- `PUT /advertising/guardrails` (`permission:ads.budgets.manage`) — Create/update scoped policy (enforces Level 1 default and validates currency).
- `GET /advertising/audit-logs` (`permission:ads.view`) — Append-only workspace advertising audit trail.
- `GET /advertising/fx-rates` (`permission:ads.reports.view`) — Verified FX rates (`base`, `quote`, `rate_decimal`, `source`, `as_of_at`).

## Later Track 3 Endpoints (Phases C–I)

Native campaign/ad-group/ad-set/creative/audience/tracking/lead/rule/report routes are added contract-first in their respective phases.
