# Deployment & Environment Strategy

## 1. Environment topology

| Environment | Purpose | Data | External side effects |
|---|---|---|---|
| Local | developer workflow | synthetic/local | disabled or provider sandbox only |
| CI | repeatable tests/builds | ephemeral synthetic | mocked/fixture only |
| Development | shared integration | synthetic | sandbox/test accounts |
| Staging | release candidate and UAT | synthetic or approved masked data | sandbox by default; explicitly approved test account only |
| Production | customer workload | customer data | enabled only for approved connectors/scopes |

Never share production OAuth apps, secrets, databases or storage buckets with non-production environments.

## 2. Application topology

- Web: static React build served through CDN/reverse proxy.
- API: Laravel PHP-FPM behind TLS-terminating load balancer/reverse proxy.
- Queue workers: separate process groups by queue priority and resource profile.
- Scheduler: one controlled scheduler process/leader.
- Reverb: dedicated real-time service or managed equivalent behind TLS.
- Database: managed MySQL 8.4 LTS with automated backups, encryption and private networking.
- Redis: managed Redis 7.4 LTS or currently supported compatible release, private network and authentication/TLS.
- Object storage: S3-compatible private buckets, lifecycle rules and CDN for authorized public assets.
- Media processing: isolated worker pool with CPU/memory/time limits.
- Secrets/KMS: managed service; no secrets baked into images.

## 3. Deployment model

Use immutable versioned container images, built once and promoted through environments. Pin base image digests or explicit patch versions. Run dependency, license, vulnerability and secret scans during CI. Generate SBOM for release artifacts.

Recommended deployment sequence:
1. Validate migration compatibility and backup status.
2. Deploy backward-compatible migrations (expand phase).
3. Deploy API/worker image.
4. Deploy frontend assets with cache-safe hashed filenames.
5. Run readiness and smoke checks.
6. Enable feature flags gradually.
7. Monitor error rate, queue lag, provider failures and key business flows.
8. Contract old schema only after all app versions no longer depend on it.

Use expand/contract migrations; avoid destructive schema changes in the same release that stops using old columns.

## 4. Local development dependencies

Local development runs natively on Laragon (MySQL 8.4, Redis, Mailpit) with no Docker; `scripts/bootstrap.ps1` checks the services and `scripts/local-db.sql` creates the databases and app user. Media uses the signed local disk (`MEDIA_DISK=local`), uploaded and downloaded through signed, expiring URLs under `/api/v1/media/signed/*` (D-228); deployed environments set `MEDIA_DISK=media` and the `AWS_*` keys for S3 or an S3-compatible store.

## 5. Configuration and secrets

Use `.env.example` as a key inventory, not a secret store. Validate required variables at boot. Separate public `VITE_*` variables from server secrets; never put provider keys, database URLs or OAuth client secrets in frontend build variables.

Secret rotation procedure: create new version → deploy consumers → verify usage → revoke old version → record rotation. Rotate immediately after suspected exposure.

## 6. Database and storage operations

- Automated encrypted backups at least daily; point-in-time recovery where the managed service supports it.
- Define RPO/RTO with product and commercial owners before launch. Initial target proposal: RPO ≤ 15 minutes and RTO ≤ 4 hours for core production data, subject to hosting design/cost.
- Perform restore drills at least quarterly and after major infrastructure changes.
- Object storage versioning/lifecycle and deletion behavior must be documented.
- Test migrations against production-sized masked datasets before high-risk releases.

## 7. Health and readiness

Provide `/api/v1/health/live` (process liveness) and `/api/v1/health/ready` (dependency readiness). Readiness must check required DB/cache/storage dependencies with short timeouts. Do not expose secret values, hostnames or internal diagnostics publicly.

## 8. Rollback

- Keep previous immutable app images and frontend assets available.
- Roll back application code only when schema is backward-compatible.
- Use forward-fix for irreversible migrations; do not restore production DB as a routine code rollback.
- Pause publishing/automation workers if a release risks duplicate or incorrect external actions.
- Preserve idempotency/outbox records during rollback.

## 9. Launch gates

- TLS, HSTS and security headers enabled.
- Backup and restore test passed.
- Monitoring, paging and runbooks owned.
- OAuth redirect URIs and provider app configurations verified.
- Rate limits and spend caps configured.
- Terms, privacy, cookie and subprocessor disclosures approved for target market.
- Staging UAT and rollback rehearsal complete.
