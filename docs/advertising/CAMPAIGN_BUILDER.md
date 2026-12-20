# Unified & Native Campaign Builders

AutoCanvas provides **both** workflows without flattening native platform capabilities:

1. **Unified Campaign Builder (`/advertising/campaigns/new`):** Captures a shared campaign brief (name, brand, objective, offer, landing page, schedule, core creative concept, budget allocation, UTM parameters), then renders per-platform native variation panels for each selected provider.
2. **Dedicated Native Workspaces (`/advertising/{meta,google,tiktok,linkedin}`):** Exposes full provider-native hierarchies, bidding strategies, placements, keywords, Asset Groups (Google PMax), Campaign Groups (LinkedIn), and Smart+ settings (TikTok).

## Partial Multi-Platform Launch Consistency

- Each provider submission produces an independent status record.
- If Meta accepts and Google fails validation, AutoCanvas **never** reports the campaign as "fully launched".
- Network timeouts enter reconciliation (`UNKNOWN_OUTCOME`) instead of blindly retrying and risking duplicate campaigns.
