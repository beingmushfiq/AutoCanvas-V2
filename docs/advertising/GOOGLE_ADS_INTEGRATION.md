# Google Ads Integration (`v26.x`)

- **Official Documentation:** https://developers.google.com/google-ads/api/docs/campaigns
- **Access Levels:** https://developers.google.com/google-ads/api/docs/api-policy/access-levels
- **Conversions:** https://developers.google.com/google-ads/api/docs/conversions/overview
- **Pinned API Version:** `v26.x` (`v22` sunset October 7, 2026)

## Critical 2026 Access Change (Developer Token Sunset)

- Google Ads API developer tokens were **sunset on September 9, 2026**.
- Authentication uses **Google Cloud Project-level API access** (`Test`: 15k ops/day, `Explorer`: 2,880 prod ops/day, `Basic`, `Standard`).
- Do **not** build new flows around obsolete developer tokens.

## Native Structure by Campaign Type

Google Ads is **not** forced into a Meta-style Ad Set model:

- **Search / Display / Demand Gen / Shopping / App:** `Campaign → Ad Group → Ads / Keywords / Criteria / Assets`
- **Performance Max:** `Campaign → Asset Groups → Headlines / Long Headlines / Descriptions / Images / Logos / Audience Signals / Search Themes / Listing Groups`

## Conversions & Offline Imports

- Use the **Data Manager API** for new offline/first-party conversion workflows alongside Google Ads conversion actions.
- Preserve exact attribution model and conversion window metadata on every report snapshot.

## Known Limitations

- Some campaign types (including certain YouTube/video operations) have read-only or restricted write access; the capability registry surfaces exact availability per account.
- Billing setup and payment methods live in Google Ads UI (not managed via AutoCanvas).
