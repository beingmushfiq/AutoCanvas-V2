# Conversion Tracking & Attribution

## Provider Integrations

- **Meta:** Meta Pixel + Conversions API (CAPI) with `event_id` deduplication and diagnostics.
- **Google:** Google Ads Conversion Actions + Google Tag + **Data Manager API** for offline/first-party imports.
- **TikTok:** TikTok Pixel + Events API with deduplication.
- **LinkedIn:** Insight Tag + Conversions API (where authorized).

## Attribution Truthfulness Rules

- Always store and display the native **attribution model**, **attribution window**, **reporting source**, **currency**, and **data freshness timestamp**.
- Never silently sum conversions or ROAS across incompatible attribution windows.

## UTM Management & Privacy

- Reusable UTM templates (`utm_source`, `utm_medium`, `utm_campaign`, `utm_content`, `utm_term`) generate consistent destination URLs without overwriting user-approved URLs silently.
- Hash PII (SHA-256) strictly when required by provider specification, respect consent flags, and never forward raw customer identifiers to unauthorized AI processes.
