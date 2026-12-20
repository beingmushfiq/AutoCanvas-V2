# TikTok Ads Integration (Upgraded Smart+)

- **Official Documentation:** https://business-api.tiktok.com/portal/docs/marketing-api/v2.0
- **Legacy Reference:** https://business-api.tiktok.com/portal/docs/v1.3
- **Hierarchy:** `Campaign → Ad Group → Ad`

## Mandatory Migration (January 1, 2027)

- Starting **January 1, 2027**, legacy manual-flow creation/copy endpoints (`/open_api/v1.3/{campaign,adgroup,ad}/create/`, `/ad/aco/create/`, `/campaign/copy/task/create/`) stop supporting non-Search campaigns for **Sales**, **App Promotion**, and **Lead Generation** objectives.
- AutoCanvas targets TikTok's **Upgraded Smart+ APIs** (`/open_api/v1.3/smart_plus/campaign/create/`, etc.) for affected objectives from day one. Legacy endpoints are marked `DEPRECATED` in the capability registry.

## Key Capabilities & Flows

- **Business Center Discovery:** Enumerate authorized advertiser accounts and inspect account health.
- **Creative Formats:** Single video, single image, carousel, **Spark Ads** (existing authorized organic post promotion), catalog ads, Search, and lead generation.
- **Reporting:** Support both synchronous and asynchronous reporting task lifecycles with explicit data-freshness timestamps.
- **Conversions:** TikTok Pixel + Events API with event deduplication (`event_id`).
- **Billing:** Handled directly in TikTok Ads Manager; AutoCanvas never collects TikTok ad spend.
