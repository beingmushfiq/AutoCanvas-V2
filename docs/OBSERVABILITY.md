# Observability, SLOs & Operations

## 1. Observability model

Use structured logs, metrics and traces with correlation IDs across HTTP requests, queue jobs, AI jobs, connector calls, webhooks and publishing attempts. OpenTelemetry-compatible instrumentation is recommended. Scrub OAuth tokens, API keys, message bodies, prompts and sensitive personal data from telemetry.

## 2. Required metrics

### Platform
- request rate, latency percentiles, error rate, saturation;
- database connections/slow queries, cache hit rate;
- queue depth, oldest job age, worker failures/retries;
- websocket connection and event delivery health;
- object storage errors, media-processing duration and failed transcodes.

### Product and integrations
- connected account status and token refresh failures;
- feed ingestion lag, source freshness and deduplication rate;
- connector API latency, quota consumption, rate limits and permission denials;
- scheduled posts due, publish success/failure and reconciliation backlog;
- webhook delay, invalid signatures and duplicate event rate;
- AI provider/model latency, failure, token/media usage, estimated/actual cost and fallback;
- automation runs, policy denials, approval wait time and kill-switch activations;
- billing reservation mismatch and webhook reconciliation failures.

## 3. Initial SLO proposals

These are initial targets for validation with real workloads and hosting cost, not guarantees:

| Service | Initial target |
|---|---|
| Core API availability | 99.9% monthly |
| Core API p95 latency (excluding external provider calls) | ≤ 500 ms for standard reads/writes |
| Feed first page | p95 ≤ 1.5 s for warmed/cached data |
| Publish queue pickup | p95 ≤ 60 s after scheduled time, excluding provider outages |
| Critical notification delivery | p95 ≤ 2 min |
| RPO / RTO | ≤ 15 min / ≤ 4 hours, subject to infrastructure design |

Track external provider latency separately so third-party incidents are not misrepresented as application outages.

## 4. Alerting

Alert on sustained user-impacting failures rather than every transient error. Page on publishing backlog that risks missed campaigns, auth/token compromise, tenant isolation anomalies, critical billing reconciliation mismatch, sustained API outage, backup failure and exhausted provider quota for active production accounts.

Every alert must have an owner, severity, action link and runbook. Avoid alerts with no actionable response.

## 5. Dashboards

Maintain dashboards for platform health, API/DB/queues, connectors by provider, publishing funnel, AI usage/cost, automation safety, billing reconciliation and customer-impacting incidents.

## 6. Logging and retention

Use JSON logs with timestamp, environment, service, version, trace ID, request/job ID, tenant pseudonymous ID and outcome. Do not log full content or private conversations by default. Define retention by data class and legal requirement. Support audit logs are separate from operational logs and have tenant-visible access controls.

## 7. Incident process

1. Detect and declare incident severity.
2. Identify customer/tenant/provider scope.
3. Stop unsafe side effects (pause publishing/automation if needed).
4. Mitigate and communicate status.
5. Preserve audit/trace evidence.
6. Recover and reconcile any ambiguous publishes, payments or AI charges.
7. Complete a blameless post-incident review with actions and owners.

## 8. Runbook ownership

Each production component must have an engineering owner and backup. Keep runbooks for publishing failures, social token revocation, provider outage/quota exhaustion, AI spend anomaly, database restore, queue backlog, media-processing failure, webhook incident and security incident.

## 9. Growth-service signals

- GBP: API quota/access state, location verification, sync age, policy gate denials, review reply moderation state, retention-expiry queue and disassociation SLA.
- WhatsApp: webhook lag/signature failure, message sent/delivered/read/failed where available, template approval/rejection, opt-out rate, quality signals, flow failures, human handoff, cost and rate-limit blocks.
- Website: build queue age, build/deploy success, domain/SSL expiry, uptime, preview/release rollback, form spam rate and site performance/accessibility checks.
- UGC: creator response time, submission/revision/approval time, rights missing/expiring, asset distribution blocks, campaign budget/payout reconciliation.
- Social automation: run volume, policy denials, duplicate prevention, approval wait, side-effect outcome, opt-out, kill switch and per-provider error rate.
