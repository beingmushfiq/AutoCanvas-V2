# Definition of Done

A task is done only when its behavior is implemented, verified, documented and operable. “Works on my machine” is not completion.

## Product behavior
- Acceptance criteria are met and demonstrated in the target environment.
- Loading, empty, success, validation, forbidden, failure, retry and offline states are handled where applicable.
- Responsive behavior is checked on supported breakpoints.
- Accessibility, keyboard focus and reduced-motion behavior are reviewed.
- User-facing copy distinguishes live data, cached data, generated content and demo fixtures.

## Engineering quality
- Code follows module boundaries and agreed conventions.
- Static analysis, lint, type checks and tests pass.
- No debug code, secrets, placeholder success actions or fake integrations remain.
- Error handling is typed, observable and actionable.
- Database migrations are safe and documented; indexes and query costs are considered.
- API contract and generated client are updated where applicable.

## Security and data
- Server-side authorization covers every operation.
- Tenant isolation and role boundaries have negative tests.
- Sensitive data is encrypted/minimized and excluded from logs.
- Files, URLs, webhooks and AI inputs are validated and treated as untrusted.
- Data retention/export/deletion behavior is documented.

## External integrations and automation
- Capability availability is checked by server on every action.
- Tokens/scopes/expiry/revocation are handled.
- Rate limits, quotas, retries, idempotency and reconciliation are tested.
- No external side effect is triggered without the right permission/approval.
- Autopilot guardrails and emergency stop are verified.

## Operations
- Metrics, structured logs and trace/correlation IDs are present.
- Alerts and runbooks are updated for new failure modes.
- Deployment and rollback steps are documented.
- Feature flags and staged rollout are used for risky changes.

## Documentation and review
- User/admin/developer documentation is updated.
- Decision changes are recorded in an ADR when architectural.
- Pull request describes risk, migration, tests and screenshots/video for UI changes.
- At least one reviewer other than the author approves sensitive/security/billing changes.
