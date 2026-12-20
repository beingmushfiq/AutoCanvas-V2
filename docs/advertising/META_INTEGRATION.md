# Meta Ads Integration (`v27.0`)

- **Official Documentation:** https://developers.facebook.com/documentation/ads-commerce/marketing-api/
- **Pinned API Version:** Graph / Marketing API `v27.0` (released November 4, 2026)
- **Hierarchy:** `Campaign → Ad Set → Ad → Creative`
- **Access Tier Terminology:** Marketing API Access Tier (`Limited access` / `Full access`)

## Breaking Changes Enforced (`v26.0` / `v27.0`)

- **Removed placements/features (`v26.0`, enforced Oct 27, 2026):** Instagram Explore Feed, Messenger Stories, `poll_spec`, and Commerce Order Management are not offered.
- **WhatsApp Status Ads:** Use `wamo_whatsapp_identity_spec`.
- **Lookalikes (`v27.0`):** Rejects `country` / `location_spec` inside `lookalike_spec`.
- **Catalogs (`v27.0`):** Use `/{catalog-id}/items_batch`.
- **Verification (`v27.0`):** Use `phone_otp_verification_type`.

## Required Scopes & Permissions

- `ads_management` — Campaign, ad set, ad, and creative mutations.
- `ads_read` — Insights and read-only campaign inspection.
- `business_management` — Business Manager asset discovery.
- `pages_show_list`, `pages_read_engagement` — Eligible Page post promotion.
- `leads_retrieval` — Lead Ads responses (requires separate review).

## Safety Rules

- Create new ads in `PAUSED` state by default; require explicit confirmation to launch.
- Enforce **Special Ad Categories** (`HOUSING`, `EMPLOYMENT`, `CREDIT`, `ISSUES_ELECTIONS_POLITICS`) targeting restrictions server-side.
- Verify webhook signatures using `X-Hub-Signature-256`.
- Store system-user/long-lived tokens encrypted via `SecretVault`; never expose to the browser.
