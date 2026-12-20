# LinkedIn Ads Integration (`202611`)

- **Official Documentation:** https://learn.microsoft.com/en-us/linkedin/marketing/
- **Ads Overview:** https://learn.microsoft.com/en-us/linkedin/marketing/integrations/ads/ads-overview
- **Pinned Version Header:** `Linkedin-Version: 202611` + `X-Restli-Protocol-Version: 2.0.0` (monthly versions expire after 12 months; `202511` sunset November 16, 2026).

## Native Hierarchy

`Sponsored Account → Campaign Group → Campaign → Creative`

LinkedIn is **not** forced into Meta's `Campaign → Ad Set → Ad` hierarchy.

## Targeting & Formats

- Professional criteria: job titles, job functions, industries, company attributes, seniority, locations, Matched Audiences, exclusions.
- Formats: Single Image, Video, Carousel, Document, Conversation, Message (where permitted), Event, and Lead Generation Forms.
- Enforce LinkedIn minimum audience sizes before launch.

## Separate Lead Sync API Requirement

- **Advertising API access does NOT grant access to submitted lead form responses.**
- Lead ingestion requires separate **Lead Sync API** Standard-tier approval (`r_marketing_leadgen_automation`). Until approved, LinkedIn leads display honestly as `REQUIRES_APPROVAL`.

## Billing Limitation

- LinkedIn offers **no Billing API**. All payment methods, invoices, and credit lines are managed directly in LinkedIn Campaign Manager. AutoCanvas links out cleanly instead of inventing billing API controls.
