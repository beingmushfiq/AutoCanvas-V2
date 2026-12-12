# Release Readiness Checklist

## Product and UX
- [ ] Scope and acceptance criteria approved.
- [ ] Feature flags, rollout percentage and kill switch configured.
- [ ] Responsive, keyboard, screen reader and reduced-motion checks complete.
- [ ] Empty/error/permission/unsupported states verified.
- [ ] User-facing release notes and help content ready.

## Code and data
- [ ] CI, static analysis, unit/integration/E2E suites green.
- [ ] OpenAPI contract lint and compatibility check green.
- [ ] Dependency/container/license/secret scans reviewed.
- [ ] Migrations tested against realistic data; rollback/forward-fix plan ready.
- [ ] Backup verified; restore drill current.

## Security and privacy
- [ ] Threat model updated for new data/actions.
- [ ] No unresolved critical/high vulnerability.
- [ ] Tenant/role denial tests pass.
- [ ] Secret and OAuth scopes reviewed.
- [ ] Data retention/deletion/export behavior checked.
- [ ] AI subprocessors, prompt data and disclosure checked.

## Social publishing and automation
- [ ] Connector app status, scopes and account eligibility verified.
- [ ] Per-account capability registry is accurate.
- [ ] Test account and media constraints verified.
- [ ] Publish idempotency/reconciliation tested.
- [ ] Rate limits and provider quota monitoring active.
- [ ] Approval policy, budget cap, post cap and emergency stop tested.
- [ ] No unsupported button or misleading success state.

## Billing
- [ ] Managed AI estimate/reservation/reconciliation tested.
- [ ] BYOK secret storage and route selection tested.
- [ ] Payment webhooks verified/idempotent.
- [ ] Entitlement and grace-period behavior verified.
- [ ] Customer invoices/tax behavior checked for enabled markets.

## Operations
- [ ] Dashboards and alerts updated.
- [ ] On-call owner and backup assigned.
- [ ] Runbooks updated and accessible.
- [ ] Staging smoke/UAT passed.
- [ ] Rollback/feature disable rehearsal completed.
- [ ] Customer support informed of known limitations.

**Release decision:** Go / Conditional Go / No Go. Record approver, date, release version and outstanding risks.

## Additional growth-service release checks

- [ ] Google Business Profile API approval and written third-party policy path confirmed; retention/consent/disassociation verified; review API alpha behavior monitored.
- [ ] WhatsApp WABA/phone permissions, webhook signature checks, approved templates, opt-in evidence, suppression and current pricing/limits verified.
- [ ] Website build isolation, domain proof, SSL, backup, preview, deployment, rollback, XSS/SSRF and form privacy tests complete.
- [ ] UGC contracts/releases/licenses, paid-media usage, territory, term, disclosure and rights-expiry blocks verified.
- [ ] Social automation provider policy review, anti-spam limits, role revocation, approvals and global emergency stop tested.
