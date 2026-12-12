# Social & External Integrations

## 1. Integration principle

AutoCanvas integrates through official APIs, approved OAuth apps, licensed data providers and explicitly permitted public sources. It must not bypass access controls, scrape logged-in/private feeds, evade rate limits, impersonate users or misrepresent API coverage.

Build one adapter per provider behind a common connector contract. Store current capability at the connected-account level; one provider may expose different features according to account type, permissions, app-review status and region.

## 2. Provider capability matrix

This is an integration planning matrix, not a guarantee that all features are available to every account. Each adapter completes a live verification checklist before a capability is marked production-ready.

| Provider | Initial target | Capability families to evaluate | Main constraints |
|---|---|---|---|
| Facebook Pages | Pages | publishing, comments, insights, eligible messaging, Page metadata | Meta app review, Page tasks/roles, scopes, API version and account eligibility |
| Instagram | Professional accounts | image/video/reel/carousel publishing, comments, insights, eligible messaging | professional account eligibility, linked Page/permissions as applicable, scopes and media rules |
| LinkedIn | Member and organization accounts | create posts, read/manage eligible content, comments, reactions, analytics | product approval, member/org permissions, account type and API access tier |
| TikTok | Creator accounts | video/photo direct post or upload-to-draft, profile/content data where permitted | `video.publish` approval/user grant; unaudited direct posts are private; UX and content policy requirements |
| YouTube | Channels | video upload, metadata, comments, channel/video analytics | OAuth scopes, quota, verification and upload policy |
| X | User accounts | read posts, create posts, replies, engagement and metrics where available | plan/pricing, rate limits, endpoint availability and policy |
| Threads | User accounts | publish supported media/text, replies and insights | scopes, account eligibility, app review and product availability |
| Pinterest | Business/eligible accounts | create/manage Pins and boards, analytics | app access tier, scopes and endpoint rules |
| WhatsApp Business Platform / Cloud API | business messaging | WABA/phone onboarding, inbound/outbound messages, approved templates, webhooks, flows and analytics where enabled | Meta app review, permissions, business verification/onboarding, opt-in, template/category/window/quality/price rules; see `WHATSAPP_AUTOMATION.md` |
| WhatsApp Channels | separate research/monitoring capability | public channel discovery and authorized research data where eligible | do not conflate Channels with Cloud API; do not assume general channel publishing or inbox API |
| Google Business Profile | verified business locations | account/location info, profile edits, posts/media, reviews, insights and notifications where approved | API access approval, active verified profile prerequisite, strict third-party policy, 30-day limited-cache rule and no automatic action without express consent; see `LOCAL_PRESENCE_AND_REPUTATION.md` |

## 3. Official documentation starting points

Engineering must confirm current documentation, app review requirements, terms and API versions at implementation time:

- Meta Graph API: https://developers.facebook.com/docs/graph-api/
- Instagram Platform: https://developers.facebook.com/docs/instagram-platform/
- LinkedIn API documentation: https://learn.microsoft.com/en-us/linkedin/
- TikTok Content Posting API: https://developers.tiktok.com/doc/content-posting-api-get-started/
- YouTube Data API: https://developers.google.com/youtube/v3/docs
- YouTube quota calculator: https://developers.google.com/youtube/v3/determine_quota_cost
- X API documentation: https://docs.x.com/
- Threads API: https://developers.facebook.com/docs/threads/
- Pinterest API: https://developers.pinterest.com/docs/api/v5/
- Meta Content Library: https://developers.facebook.com/documentation/meta-content-library/
- WhatsApp Business Platform: https://developers.facebook.com/documentation/business-messaging/whatsapp/overview
- WhatsApp Business Management API: https://developers.facebook.com/docs/whatsapp/business-management-api/guides/
- WhatsApp webhooks: https://developers.facebook.com/docs/graph-api/webhooks/getting-started/webhooks-for-whatsapp/
- Google Business Profile API policies: https://developers.google.com/my-business/content/policies
- Google Business Profile prerequisites: https://developers.google.com/my-business/content/prereqs
- Google Business Profile Reviews API: https://developers.google.com/my-business/content/reviews-api

API docs and policies change. Keep a dated integration verification record for each release.

## 4. Connector contract

Each connector implements a common interface conceptually similar to:

```text
ProviderConnector
  getAuthorizationUrl(workspace, brand, requestedScopes, state)
  exchangeAuthorizationCode(code, state)
  refreshCredentials(connection)
  revokeCredentials(connection)
  discoverAccounts(connection)
  inspectCapabilities(account)
  validateContent(account, destinationVariant)
  publish(account, destinationVariant, idempotencyKey)
  reconcilePublish(account, providerOperationId)
  fetchFeed(account, cursor, window)
  fetchMetrics(account, externalPostIds, window)
  fetchInbox(account, cursor)               # optional capability
  performInteraction(account, action)       # optional capability
  verifyWebhook(headers, rawBody)             # optional capability
  normalizeError(providerError)
```

Optional methods return explicit unsupported capability, not an empty success. Provider-specific behavior stays inside the connector or its supporting domain adapter.

## 5. Capability registry

Stable granular capability keys include:

- `account.read_profile`, `feed.read_connected`, `feed.read_public_discovery`;
- `content.publish.text`, `.image`, `.carousel`, `.video`, `.short_video`, `content.upload_as_draft`;
- `content.read_own`, `comments.read`, `comments.reply`, `comments.moderate`;
- `messages.read`, `messages.reply`, `engagement.react`, `engagement.share`;
- `analytics.account.read`, `analytics.content.read`, `ads.read`, `ads.manage`.

Each record includes `status`, restrictions, required scopes, account type, provider app review state, `verified_at`, `expires_at`, evidence reference and last error. Status values: available, unavailable, approval_required, scope_missing, account_ineligible, temporarily_degraded, unknown.

The UI uses capability data to render actions. Backend services re-check capability and permission immediately before acting; stale frontend capability is never sufficient authorization.

## 6. OAuth lifecycle

1. Create short-lived, single-use OAuth state bound to current user, workspace, brand and provider.
2. Use PKCE when supported; validate redirect URI against allowlist.
3. Request least-privilege scopes and explain why each is needed.
4. Exchange code server-side only.
5. Encrypt tokens using KMS/envelope encryption; record key version and expiry.
6. Discover accounts and ask the user to select accounts to attach to the brand/workspace.
7. Query capabilities and record granted scopes/restrictions.
8. Refresh before expiry with lock protection; handle token rotation.
9. Revoke/delete on disconnect; purge tokens and schedule derived-data cleanup according to retention policy.
10. Notify users when scopes are removed, authorization expires or reauthorization is required.

Never log OAuth codes, access/refresh tokens, client secrets or complete authorization headers.

## 7. Feed discovery sources

“Unrestricted discovery” means broad coverage of **authorized** sources: connected accounts, public endpoints, approved partner APIs, licensed datasets, permitted search providers and user-submitted URLs. It does not mean crawling all social content.

Every feed item carries provider/source ID, source type and authorization basis, canonical URL where available, author identity where permitted, published/collected timestamps, fields collected, freshness/coverage labels and available actions under source terms/API capabilities.

A user-supplied URL fetcher must defend against SSRF, private IP ranges, DNS rebinding, redirects to internal addresses, oversized files and disallowed MIME types.

## 8. Publishing lifecycle

Per destination:

`draft → validation → approval gate → scheduled/queued → publishing → provider accepted → reconciliation → published`

Failure/alternate states: `validation_failed`, `needs_approval`, `needs_reauthorization`, `rate_limited`, `provider_failed`, `unknown_outcome`, `cancelled`, `expired`.

A provider's accepted response is not always equivalent to successful public publication. Reconcile asynchronously where the API provides status endpoints or webhooks. An ambiguous timeout must be checked before retry to avoid duplicate posts.

## 9. Rate limits, retries and quotas

- Maintain provider/account/endpoint-specific rate-limit buckets.
- Respect `Retry-After` and provider quota headers.
- Use exponential backoff with jitter for transient errors; do not retry permanent validation/permission errors.
- Queue expensive media uploads separately from lightweight reads.
- Add circuit breakers for provider outages.
- Persist provider request IDs and redacted error responses.
- Reserve idempotency keys and locks before side effects.

## 10. Integration launch checklist

- [ ] Current official docs and API version reviewed.
- [ ] Terms/policy and data use reviewed.
- [ ] Required app products/scopes identified.
- [ ] Developer app registered and secrets stored securely.
- [ ] Redirect URIs, webhook URL and domain verified.
- [ ] Test users/accounts provisioned.
- [ ] Sandbox/fixture contract tests pass.
- [ ] Permission and denial flows tested.
- [ ] Per-account capability registry implemented.
- [ ] Rate-limit and quota handling implemented.
- [ ] Publish reconciliation and duplicate prevention tested.
- [ ] Reauthorization and revocation tested.
- [ ] App review/audit status documented.
- [ ] Production support owner and alert set.


## 11. Additional service connectors

### Google Business Profile / Reviews

Treat as a separate integration family from Google OAuth for other Google products. API access requires approval and the GBP third-party policies contain special restrictions on indirect programmatic access for end-clients. In particular, do not route agency/client automation through an assumed shared AutoCanvas project. Obtain written policy guidance before enabling SaaS automation. Keep profile and review content within the provider retention restrictions; do not exceed 30 days for limited permitted temporary storage. Review API v1alpha is isolated behind an adapter and only exposes verified locations. Reply writes require client authorization and specific express consent; re-read to confirm moderation state.

### WhatsApp Business Platform

Use the Cloud API and Business Management API for WhatsApp Business Accounts and phone numbers. Verify webhook signatures; persist deduplicated message/status events. Template approval, customer consent/opt-out, allowed message category, current customer-service window, quality status, messaging limits and message pricing are pre-send gates. WhatsApp Channels remain a distinct integration.

### Website deployment providers

A website deployment adapter exposes create/update project, validate domain, build preview, deploy immutable release, inspect deployment and rollback. Choose a first provider; treat tokens, build settings, DNS changes and customer code as privileged data. Never give provider credentials to browser code.

### UGC / creator operations

Creator services may use first-party creator accounts, invited external creators and (later) a vetted marketplace. Every imported or created asset carries provenance and rights metadata. A distribution adapter must inspect the intended channel, territory, paid-ad/whitelisting and license term before publishing.

See `docs/SERVICE_INTEGRATION_MATRIX.md` and each service-specific document.
