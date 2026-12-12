# ADR-0005: Scoped Configurable Autonomy

- **Status:** Accepted
- **Decision date:** 2026-12-12

## Context
Users want both hands-on assistance and automatic execution. Publishing, messaging, spending and moderation can affect public reputation or incur costs.

## Decision
Provide Assistant, Copilot and Autopilot modes scoped by organization, workspace, brand, account, workflow and action. Default to Assistant. Autopilot actions require explicit allowlists, budgets, frequency limits, approvals where configured, runtime policy checks and an emergency stop.

## Consequences
- Permission is checked at execution time, not only workflow creation.
- Material content changes invalidate prior approval.
- Workflow runs need durable step ledgers, idempotency and audit evidence.
