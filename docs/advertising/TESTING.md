# Advertising Testing Strategy

## Automated Test Layers

1. **Foundation & Guardrail Tests (`Track3AdvertisingFoundationTest`):**
   - Honest provider registry (zero simulated adapters in runtime).
   - Unconfigured provider refusal (`503 advertising.not_configured`).
   - Entitlement gating (`ad_accounts`: Free=0 blocked, Creator=1 allowed).
   - Kill-switch enforcement (`ads.read_only`, `ads.pause_mutations`, `ads.pause_budget_increases`).
   - Financial guardrails: default Level 1, AI budget increase hard-blocked at **all** autonomy levels (1–4), daily/lifetime/monthly/increase-% checks, currency mismatch rejection.
   - Append-only `advertising_audit_logs` immutability (update/delete throws).
2. **Cross-Tenant Isolation (`CrossTenantIsolationTest`):** Every workspace-scoped `/advertising/*` route with both 404 isolation checks and owner positive controls.
3. **Provider Contract Tests (Phases C–D):** `Http::fake()` fixtures modeled against official Meta `v27.0`, Google Ads `v26.x`, TikTok Smart+, and LinkedIn `202611` schemas. Mocks never substitute for live verification.
4. **Frontend Tests:** Accessibility (`axe`), keyboard support, honest empty/approval-pending states, no fabricated metrics.
5. **Live Verification (External Machine):** Test-account and approved production-account runs tracked separately in `PRODUCTION_READINESS.md`.
