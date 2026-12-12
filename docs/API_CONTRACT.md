# API Contract & Backend Conventions

## 1. Contract-first rule

`contracts/openapi.yaml` is the initial machine-readable contract. Extend it before or alongside every endpoint implementation. Generate TypeScript API types/client code from it; do not maintain divergent manual DTO definitions.

## 2. Base and format

- Base path: `/api/v1`.
- JSON request/response, UTF-8.
- Dates: RFC 3339 in API responses; persist UTC.
- IDs: UUIDv7/ULID strings.
- Money: integer minor units plus ISO 4217 currency.
- Pagination: cursor-based for feeds and streams; page/limit for small admin lists.
- Idempotency: required for creation of external side effects and retryable AI jobs.

## 3. Authentication

First-party browser SPA uses secure Laravel Sanctum session cookies with CSRF protection on a deliberate same-site deployment topology. Non-browser API clients may use scoped API tokens. Do not put access tokens in localStorage. OAuth tokens for social/AI integrations are never returned by the API.

Every authenticated request resolves user and active workspace membership. A client workspace hint is not authorization; the server verifies membership and resource ownership for every request.

## 4. Standard error

```json
{
  "error": {
    "code": "content.version_conflict",
    "message": "This content changed since you opened it.",
    "details": {"current_version": 4},
    "request_id": "req_01..."
  }
}
```

Use meaningful statuses: 400 malformed request, 401 unauthenticated, 403 unauthorized, 404 not found (including hidden cross-tenant records), 409 state/version conflict, 422 validation, 429 rate limit, 500 unexpected failure, 503 temporary dependency outage. Never expose stack traces, SQL or provider secrets.

## 5. Validation and state transitions

- Validate input with request objects and shared domain rules.
- Validate platform-specific media/content constraints before scheduling and again immediately before publication.
- State transitions are explicit application commands, not arbitrary status-field updates.
- Approval applies to an immutable content version.
- Immediate publish requires explicit destination selection and confirmation.
- A user cannot approve their own content if workspace policy disallows it.

## 6. Idempotency and concurrency

For external side effects, require `Idempotency-Key` or stable internal operation key. Persist key, request hash and result. Repeating same key/body returns original result; same key with different input returns 409.

Use optimistic concurrency (`version` or `If-Match`) for content/settings. Use DB locks for scheduler/automation claims. Reconcile ambiguous provider outcomes before retrying.

## 7. Pagination, filtering and limits

Feed cursors are opaque, deterministic and bound to workspace/filter state. Reject invalid filter combinations. Apply API limits by user/workspace/route and expensive AI/media operations must reserve quota. Return `Retry-After` when relevant.

## 8. Versioning

Non-breaking additive fields are allowed. Breaking changes require a new major API path or announced migration window. Maintain OpenAPI changelog and generated-client compatibility tests.

## 9. Initial endpoint inventory

The OpenAPI file gives a first-pass contract for current user/workspaces, brands, provider catalog/OAuth/account listing, feed/explanation, content/version/generation, review/approval, publishing destinations and automation workflows. Add Inbox, Analytics, Billing, Advertising, Team, export/deletion and marketplace endpoints in their epics. Do not add endpoints without permission tests and acceptance criteria.

## 10. Growth-service endpoint families

The OpenAPI contract must be extended with these resource families before implementing their controllers:

- `business-locations`: authorized location list/detail, profile change requests, supported posts/media and location capability state.
- `business-locations/{id}/reviews`: list/search/summary; `reviews/{id}/reply` for draft, approval and explicit provider submission. Keep provider resource IDs separate from AutoCanvas IDs.
- `whatsapp/accounts`, `whatsapp/phone-numbers`, `whatsapp/conversations`, `whatsapp/messages`, `whatsapp/templates`, `whatsapp/flows`, `whatsapp/campaigns`, `whatsapp/consents`.
- `websites`, `websites/{id}/pages`, `revisions`, `domains`, `forms`, `deployments`, `rollback`.
- `ugc/campaigns`, `creators`, `invitations`, `applications`, `deliverables`, `rights-grants`, `approvals`, `payment-milestones`.
- `social-automation/recipes`, `workflows`, `dry-runs`, `runs`, `pause`, `kill-switch`.

All resources are workspace-scoped, cursor/paginated where appropriate and policy-protected. Webhook routes are provider-signed inbound endpoints and are not authenticated with a user's browser session. Use idempotency keys for create/send/deploy/reply/publish actions.
