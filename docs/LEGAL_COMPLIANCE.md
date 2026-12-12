# Legal, Platform Policy & Data Governance Workstream

This document is an engineering checklist, not legal advice. Before operating in a country or enabling a feature, obtain qualified legal/compliance review for the relevant business model, data categories and platform terms.

## 1. Global market readiness

Maintain a market-readiness register by country/region covering:
- entity/tax and invoicing requirements;
- consumer subscription, renewal, cancellation and refund rules;
- privacy, cookie, marketing and data-subject rights;
- data transfers, residency and subprocessors;
- AI transparency, synthetic media and automated decision rules;
- accessibility obligations;
- sanctions/export controls and restricted services;
- local payment methods and currency handling;
- language, support and contract localization.

Do not infer that a “global launch” means every market is enabled on day one. Use a market feature flag until legal, payments, support and data-processing prerequisites are satisfied.

## 2. Social network and content rights

- Review each provider's current developer terms, API terms, brand guidelines and data retention obligations before implementation and at least quarterly.
- Use only authorized APIs, licensed data sources, user-provided URLs and permitted public-source access. Do not bypass login, access controls, rate limits or robots/contract restrictions.
- Store source attribution, retrieval time, source URL/ID, permitted usage, retention limit and deletion mechanism for external content.
- Respect provider deletion and data refresh requirements. A provider's API access is not a blanket license to republish, train on or commercially exploit content.
- Obtain user confirmation that uploaded assets and supplied brand materials are authorized for use.
- Provide a process for rights complaints, takedown requests and repeat infringement handling.
- Generated content should not impersonate, misappropriate likeness/voice or replicate protected assets without authorization.

## 3. AI transparency and synthetic media

- Disclose AI-generated or materially AI-edited media where required by applicable law, platform rule or user context.
- Obtain explicit consent and rights for voice cloning, likeness generation or use of identifiable individuals.
- Label generated claims and provide source provenance for research summaries. Avoid fabricating citations, statistics, testimonials or endorsements.
- Provide human review and correction mechanisms for high-impact content and sensitive sectors.
- Maintain model/provider inventory, purpose, data sent, retention, region, subprocessor and opt-out settings.

## 4. Privacy governance

Maintain a Record of Processing Activities or equivalent internal data inventory. For each data class identify controller/processor role, purpose, lawful basis/consent where applicable, source, data subject, recipient, region, retention and deletion behavior.

Special review is required for private messages, contact details, audience analytics, employee data, minors, location data and sensitive personal data. Do not ingest or analyze sensitive categories unless the feature has a clear lawful basis, safeguards and explicit product approval.

Provide privacy notice, cookie controls where applicable, data export, correction, deletion and support contact. Execute appropriate data-processing/subprocessor agreements where required.

## 5. Marketing and communications

- Ensure outbound messaging, comment replies, campaign targeting and email integrations comply with anti-spam/marketing consent rules.
- Preserve consent, opt-out/suppression and source evidence where relevant.
- Do not use scraped contact lists or automate unsolicited bulk direct messages.
- Apply frequency limits and allow users to preview/approve outbound campaigns.

## 6. Records and legal holds

Distinguish operational logs, audit trails, content records, billing/tax records and provider-sourced data. Retention periods must be configurable by data class and jurisdiction. A legal hold may pause deletion only for the records within its scope and must be auditable.

## 7. Launch sign-off

Before a market/feature flag is enabled, record approval from product, engineering/security, legal/privacy, finance and customer support as relevant. Document unresolved restrictions in the UI/help center rather than hiding them.

## 8. Local presence, messaging, websites and UGC

- **Google Business Profile:** follow API policies, third-party representation rules, business-owner transparency, authorization for review/Q&A responses, express consent for programmatic changes, provider data retention and easy disassociation. Do not imply Google endorsement. Treat access/architecture as a specific legal and policy release gate.
- **WhatsApp:** maintain valid opt-in records by purpose; honor opt-outs; use approved templates and the correct message category; follow applicable customer-service windows, pricing, quality and business messaging policies; do not send unsolicited marketing.
- **Website Development:** obtain customer authorization for domain, brand assets and content. Provide privacy/cookie/consent and accessibility controls; implement applicable consumer, data-protection, e-commerce, copyright and electronic communications rules in each market.
- **UGC:** use signed creator/talent releases and licenses covering exact channel, territory, duration, paid-ad use, edits, sublicensing and exclusivity. Verify music/location/third-party asset rights. Clearly disclose paid, gifted, incentivized and synthetic content as required. Never generate fake consumer reviews or testimonials.
- **Social automation:** comply with each network's automation, spam, messaging, rate, content and developer policies; prohibit fake engagement and manipulative behavior.
