# Provider Capability Matrix

Every control in AutoCanvas consults `advertising_account_capabilities`. Capability states use this strict enum:

- `AVAILABLE` — Verified and writable via official API.
- `LIMITED` — Supported with platform-specific constraints (e.g., campaign type restrictions).
- `READ_ONLY` — Reporting or retrieval only; mutations disabled.
- `REQUIRES_APPROVAL` — Waiting for provider app review or program tier approval.
- `REQUIRES_ACCOUNT_SETUP` — Requires customer-side setup (billing method, verification, tag install) in the provider UI.
- `UNAVAILABLE` — Not offered by the official API.
- `DEPRECATED` — Legacy endpoint scheduled for sunset; blocked for new writes.
- `TEMPORARILY_DISABLED` — Disabled via `/admin` kill switch or incident response.

## Current Baseline Matrix (Dec 2026 — Pre-Credentials)

| Capability | Meta Ads (`v27.0`) | Google Ads (`v26.x`) | TikTok Ads (Smart+) | LinkedIn Ads (`202611`) |
|---|---|---|---|---|
| Account discovery | `REQUIRES_APPROVAL` | `REQUIRES_APPROVAL` | `REQUIRES_APPROVAL` | `REQUIRES_APPROVAL` |
| Campaign read/sync | `REQUIRES_APPROVAL` | `REQUIRES_APPROVAL` | `REQUIRES_APPROVAL` | `REQUIRES_APPROVAL` |
| Campaign write/launch | `REQUIRES_APPROVAL` | `LIMITED` (type-dependent) | `REQUIRES_APPROVAL` (Smart+ required) | `REQUIRES_APPROVAL` |
| Native hierarchy | Campaign → Ad Set → Ad → Creative | Campaign → Ad Group / Asset Group → Ad | Campaign → Ad Group → Ad | Sponsored Account → Campaign Group → Campaign → Creative |
| Organic post promotion | `REQUIRES_APPROVAL` | `UNAVAILABLE` | `REQUIRES_APPROVAL` (Spark Ads) | `REQUIRES_APPROVAL` |
| Lead form ingestion | `REQUIRES_APPROVAL` (Lead Retrieval) | `REQUIRES_APPROVAL` | `REQUIRES_APPROVAL` | `REQUIRES_APPROVAL` (Separate Lead Sync API) |
| Advertiser billing API | `UNAVAILABLE` / Limited | `REQUIRES_ACCOUNT_SETUP` | `REQUIRES_ACCOUNT_SETUP` | `UNAVAILABLE` (Campaign Manager only) |
| Insights / reporting | `REQUIRES_APPROVAL` | `REQUIRES_APPROVAL` | `REQUIRES_APPROVAL` | `REQUIRES_APPROVAL` |
| Conversion events | Pixel + CAPI (`REQUIRES_APPROVAL`) | Data Manager API (`REQUIRES_APPROVAL`) | Pixel + Events API (`REQUIRES_APPROVAL`) | Insight Tag + CAPI (`REQUIRES_APPROVAL`) |

*Live capability checks run during OAuth connection and refresh; no capability is assumed solely from a connected account.*
