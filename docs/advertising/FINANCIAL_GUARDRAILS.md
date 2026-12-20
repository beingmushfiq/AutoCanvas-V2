# Financial Guardrails & AI Autonomy

Advertising spends real customer money directly on provider accounts. AutoCanvas **never** holds customer ad spend and enforces server-side financial safeguards that cannot be bypassed by UI or AI calls.

## Hierarchical Policy Resolver

Policies resolve from broadest to most specific:
`organization → workspace → brand → account → campaign`

Configurable caps (stored in the advertiser account's **native currency** as integer minor units):
- `max_daily_spend_minor`
- `max_lifetime_spend_minor`
- `max_monthly_spend_minor`
- `max_budget_increase_pct`
- `warning_threshold_pct`
- `auto_pause_enabled`

## AI Autonomy Levels (Default: Level 1)

- **Level 1 — Recommendations only (default):** AI analyzes and recommends; humans execute all changes.
- **Level 2 — Approval required:** AI prepares changes and submits an approval request.
- **Level 3 — Controlled autonomy:** AI may execute pre-authorized non-increase actions within caps (e.g., pause underperforming ad, flag anomaly).
- **Level 4 — Configurable policy-driven autonomy:** Scoped policies per workflow or campaign type.

## Non-Negotiable Budget Protection

At **ALL** autonomy levels (1, 2, 3, and 4), AI is **hard-blocked server-side** from:
1. Increasing total authorized expenditure or budget limits without explicit human approval.
2. Removing or loosening financial safeguards.
3. Activating campaigns outside approved schedules.
4. Bypassing internal approval workflows or `PlatformControls` emergency kill switches.

Every policy change and mutation is logged to the append-only `advertising_audit_logs` table.
