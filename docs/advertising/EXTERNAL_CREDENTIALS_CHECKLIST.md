# External Credentials & Approval Checklist

Keep secrets strictly in your deployment secret manager / `.env` — never commit credentials or paste them into code.

## Meta Ads (`v27.0`)
- [ ] Meta Developer App registered & Business Verification completed
- [ ] Marketing API Access Tier upgraded (`Full access` for multi-account management)
- [ ] Scopes approved: `ads_management`, `ads_read`, `business_management`, `pages_show_list`, `pages_read_engagement`, `leads_retrieval`
- [ ] Env vars: `META_ADS_APP_ID`, `META_ADS_APP_SECRET`, `META_ADS_REDIRECT_URI`, `META_ADS_API_VERSION=v27.0`

## Google Ads (`v26.x` — Project-Level Access)
- [ ] Google Cloud Project created with Google Ads API enabled (post–Sept 9, 2026 developer-token sunset)
- [ ] API Access level approved (`Explorer`, `Basic`, or `Standard`)
- [ ] OAuth consent screen verified for `https://www.googleapis.com/auth/adwords`
- [ ] Data Manager API enabled for offline/first-party conversions
- [ ] Env vars: `GOOGLE_ADS_CLIENT_ID`, `GOOGLE_ADS_CLIENT_SECRET`, `GOOGLE_ADS_REDIRECT_URI`, `GOOGLE_ADS_PROJECT_ID`, `GOOGLE_ADS_API_VERSION=v26`

## TikTok Ads (Upgraded Smart+)
- [ ] TikTok for Business Developer App registered & approved
- [ ] Upgraded Smart+ API permissions granted (mandatory Jan 1, 2027 for non-Search Sales, App Promotion, Lead Gen)
- [ ] Env vars: `TIKTOK_ADS_APP_ID`, `TIKTOK_ADS_APP_SECRET`, `TIKTOK_ADS_REDIRECT_URI`

## LinkedIn Ads (`202611`)
- [ ] LinkedIn Developer App verified with Marketing Developer Platform access
- [ ] **Separate** Lead Sync API Standard-tier approval (`r_marketing_leadgen_automation`)
- [ ] Env vars: `LINKEDIN_ADS_CLIENT_ID`, `LINKEDIN_ADS_CLIENT_SECRET`, `LINKEDIN_ADS_REDIRECT_URI`, `LINKEDIN_ADS_API_VERSION=202611`
