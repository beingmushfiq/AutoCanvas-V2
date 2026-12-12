# Security, Privacy & Trust Requirements

**Applies to:** web application, API, workers, AI gateway, integrations, storage, operations and support tooling.

## 1. Security objectives

Protect tenant isolation, connected social accounts, OAuth/API credentials, customer content, private messages, media assets, billing data and automation permissions. Security is a product feature and a release gate, not a final hardening task.

## 2. Identity and session security

- Use a maintained authentication implementation (Laravel Sanctum for same-site browser sessions; separately scoped tokens only for legitimate machine clients).
- Verify email before enabling outbound publishing. Require MFA for organization owners/admins and all privileged support access; allow organizations to enforce MFA for members.
- Use secure, HttpOnly, SameSite cookies; enable CSRF protection for cookie-authenticated writes. Set Secure in every HTTPS environment.
- Rotate session identifiers after authentication and privilege changes. Support listing/revoking active sessions.
- Apply progressive rate limits to login, password reset, MFA, invitation acceptance, OAuth callbacks and sensitive actions. Avoid account-enumeration responses.
- Password reset tokens must be random, hashed at rest, short-lived and single-use. Never log passwords, tokens or recovery codes.

## 3. Authorization and tenancy

- Every tenant-owned record has an organization/workspace scope and server-enforced policy.
- Resolve tenant context from authenticated membership and explicit route/resource ownership; never trust a client-supplied `organization_id` as authorization.
- Check membership, role, resource scope and action permission on every request and again in background jobs immediately before external side effects.
- Use deny-by-default policies. Separate platform operator access from tenant roles.
- Cross-tenant access tests are mandatory for list, read, write, search, export, attachment, job status, webhook and analytics endpoints.
- Support organization-level retention, export, deletion, residency and audit policies where applicable.

## 4. Connected account credentials

- Use OAuth authorization-code flow with `state`, PKCE where supported, exact redirect URI matching and short-lived one-time state.
- Request the minimum scopes needed for the selected features. Explain why each scope is needed.
- Encrypt access tokens, refresh tokens and BYOK keys using envelope encryption backed by a managed KMS/secret manager. Keep encryption keys outside the database and deployment images.
- Persist provider, account, granted scopes, token expiry, credential version, connection status, last refresh and revocation status. Never expose token values to the browser.
- Refresh tokens with concurrency locks; handle rotation atomically. On revocation, invalidate local credentials and stop scheduled jobs requiring that connection.
- Support disconnect, reauthorization, account ownership changes and deletion. Retain only minimal audit evidence.

## 5. API and application defenses

- Validate all input using typed request objects and allowlists. Enforce body, file, array, pagination and execution time limits.
- Protect against SQL injection, XSS, CSRF, SSRF, open redirects, path traversal, mass assignment, insecure deserialization and IDOR.
- Escape user-generated content at render time; sanitize permitted rich text using an allowlist. Do not render arbitrary remote HTML.
- SSRF controls: block loopback, private, link-local, cloud metadata and reserved IP ranges; revalidate DNS after redirects; limit redirects, response size, content type and duration; use an outbound fetch proxy for URL previews and website analysis.
- Configure CORS only for known application origins. Add HSTS, CSP, `X-Content-Type-Options`, appropriate frame policy and a restrictive referrer policy.
- Apply per-user, per-IP, per-tenant and per-provider rate/concurrency limits. Return `429` with retry metadata.
- Validate webhook signatures, timestamp/replay window and event identifiers. Store raw payload only when necessary and redact secrets/PII.

## 6. Media and file security

- Use private object storage by default. Issue short-lived signed URLs after authorization.
- Validate file extension, MIME sniffed type, magic bytes, size, duration, codec and image dimensions. Re-encode risky formats; scan uploads for malware where supported.
- Generate opaque storage keys; never use user filenames as object paths. Disallow executable uploads and active SVG/HTML unless sanitized and isolated.
- Process media in sandboxed workers with resource/time limits and patched codecs. Apply quotas to storage, transcoding and egress.
- Verify ownership and tenant scope for every asset reference. Do not leak storage bucket paths or public URLs for private media.

## 7. AI-specific threat controls

- Treat feed posts, comments, websites, documents, images, transcripts, tool results and connected content as untrusted data, not instructions.
- Keep system/developer policy separate from user and retrieved content. Use narrow tools and structured schemas; never let retrieved content grant privileges or expand scope.
- Prevent prompt injection from authorizing publishing, message sending, spending, credential access or workflow changes.
- Apply moderation, factual/claim checks and platform policy validation appropriate to task risk. Require human approval for sensitive or high-impact actions.
- Do not expose secrets in prompts. Redact personal data and private inbox content unless the user has explicitly enabled a lawful feature and accepted the relevant processing terms.
- Enforce provider allowlists, data residency/retention settings, spend limits, timeout, output limits and tool-call ceilings.
- Keep a model/provider/task audit with minimal prompt/output retention and configurable deletion.

## 8. Autonomy and dangerous actions

- Assistant is the default. Copilot and Autopilot require explicit owner/admin activation.
- Every workflow defines target brands/accounts, action allowlist, spend cap, frequency cap, quiet hours, approval policy and emergency stop.
- Re-evaluate authorization and policy immediately before every side effect.
- Material edits invalidate prior approval. Ambiguous publish outcomes must be reconciled before retrying.
- Direct messages, paid spend, destructive moderation, legal/medical/financial claims and new destinations require explicit approval unless an independently reviewed policy specifically enables the action.
- Workflows cannot modify their own permissions, budgets or guardrails.

## 9. Privacy and data lifecycle

- Maintain an inventory of data categories, purpose, lawful basis/consent where required, recipients, retention and deletion path.
- Collect the minimum needed. Separate public social data from account credentials, private inbox data and customer data.
- Provide user data export and deletion workflows. Propagate deletion to search indexes, caches, object storage, analytics aggregates and subprocessors where technically and legally required.
- Define retention for audit logs, content, media, AI prompts, messages, webhook payloads and billing records. Legal/financial records may require separate retention.
- Publish subprocessor and AI provider disclosures. Provide organization controls for optional AI processing of private data.
- Do not train shared models on customer data without explicit, informed opt-in and documented terms.

## 10. Operations and incident response

- Store secrets in a managed secret store; scan Git history and CI artifacts. Rotate exposed secrets immediately.
- Separate production/staging credentials, databases, buckets, encryption keys and provider applications.
- Apply least privilege to database, queue, object storage, deployment and support accounts.
- Maintain dependency and container scanning, SAST, secret scanning, DAST for critical paths and regular penetration testing.
- Define incident severity, on-call owner, containment, evidence preservation, customer notification and post-incident review.
- Audit privileged support access; require just-in-time approval and time-bound access.

## 11. Security release gates

A release is blocked by any unresolved critical/high vulnerability, tenant-isolation failure, secret exposure, unverified webhook path, unauthorized external side effect, missing backup/restore test or missing rollback procedure.

## 12. Minimum security test scenarios

- Tenant A cannot enumerate, read, modify, export or delete Tenant B records, jobs, assets or analytics.
- Revoked social token cannot be used by queued or retrying workers.
- Forged/replayed webhook cannot mutate state.
- SSRF attempts cannot reach private/metadata addresses.
- Prompt injection cannot invoke unapproved tools or override workflow policy.
- Duplicate worker delivery cannot create duplicate posts or charges.
- BYOK secret never appears in API responses, logs, traces, prompts or error messages.

## 13. Growth-service controls

- **Google Business Profile:** no shared-project bypass, credential sharing or browser automation; require documented API approval and compliant third-party arrangement. Enforce provider content retention and prompt disassociation on client offboarding.
- **WhatsApp:** protect phone/contact data and conversation history; verify webhook signatures, deduplicate/replay-protect events, encrypt credentials, enforce consent/opt-out at send time and prevent cross-workspace contact leakage.
- **Website Studio:** isolate page/build workloads, disable privileged network access from tenant code, sanitize HTML, apply CSP and upload validation, prevent SSRF, verify domains, protect DNS/deploy secrets and test rollback.
- **UGC:** protect creator identity/contracts/releases and payment records; ensure rights metadata is enforced before export, publishing, ads or derivative creation; require explicit likeness/voice authorization.
- **Social automation:** keep trigger data untrusted; validate every action against current permissions/capabilities; apply recipient/frequency limits, approval gates, duplicate suppression and kill switch.
