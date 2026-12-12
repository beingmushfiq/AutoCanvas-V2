# WhatsApp Business Automation

**Provider target:** WhatsApp Business Platform / Cloud API. WhatsApp Channels is a separate capability and is not interchangeable with the Business Platform messaging API.

## 1. Outcomes

Allow a business to manage customer conversations, automate consent-based service and marketing journeys, send approved templates, route conversations to staff and measure delivery/quality—inside the same workspace as social content and campaigns.

## 2. Module map

- **Onboarding:** connect a WhatsApp Business Account (WABA), business phone number and business identity using supported Meta onboarding/OAuth flows; show verification, number quality, permissions and account limits.
- **Shared inbox:** contacts, conversations, message timeline, media, assignment, tags, internal notes, saved replies, status, SLA timers and escalation.
- **Message composer:** text, supported media and interactive messages; template selection and variable preview; provider capability and cost checks before send.
- **Template manager:** create/list/manage templates; category, locale, status, component preview, approval state, rejection reason and version history.
- **Flow builder:** keyword/intent/entry triggers, branching, data capture, routing, handoff, business hours and safe fallback; build only with supported API features.
- **Automation library:** welcome, FAQs, lead qualification, booking/enquiry routing, order/status updates, abandoned enquiry follow-up, support triage and post-purchase service flows.
- **Broadcast/campaigns:** segmented consented audiences, suppression lists, approved marketing templates, frequency caps, test sends and campaign analytics.
- **Quality & analytics:** sent/delivered/read/failed where returned, response times, handoff rate, template quality, quality signals and usage/cost reconciliation.

## 3. Consent and policy requirements

- Store consent evidence for each recipient and purpose: phone number, source, timestamp, language, notice/version, permitted message categories, collection method and evidence reference.
- Never send unsolicited bulk messages. Apply opt-in and opt-out/suppression checks before every outbound send, not only at campaign creation.
- Implement STOP/opt-out and equivalent natural-language intent detection with a safe manual review path; suppression must take effect immediately across all campaigns/workflows.
- Use approved message templates whenever the provider requires templates; track category and approval status. Do not send a template in `PENDING`, `REJECTED` or disabled state.
- Respect provider customer-service windows, template requirements, per-account messaging limits, quality tiers, rate limits and conversation/message pricing. Treat these as versioned provider policy configuration, not hard-coded assumptions.
- Keep authentication, utility and marketing communication use cases distinct. Never misclassify a marketing message as utility to evade policy or fees.
- Provide a user-visible consent capture mechanism and audit record. Do not infer consent from a phone number or an existing customer relationship.
- Human takeover must be available; bot/AI must identify itself where required and must not pretend to be a human.

## 4. Flow execution model

`Inbound webhook → verify signature → persist minimal event → deduplicate → resolve WABA/phone/contact → load active consent and conversation state → evaluate flow version → apply policy and capability gate → enqueue message/action → submit to Cloud API → process status webhook → update conversation → notify/hand off`.

Every outbound side effect uses an idempotency strategy, delivery-status reconciliation and a per-account/per-recipient rate limiter. Do not assume HTTP acceptance equals delivery.

## 5. AI role

AI may classify intent, suggest a reply, summarize a conversation, draft a template and extract structured fields. Before any auto-send, check tenant policy, approved templates, recipient consent, suppression, risk category, business hours and automation mode. Sensitive/high-impact requests, complaints, payment disputes and uncertain intents must escalate. Provide transcript-level AI processing controls and retention settings.

## 6. Data model additions

`whatsapp_business_accounts`, `whatsapp_phone_numbers`, `whatsapp_contacts`, `whatsapp_conversations`, `whatsapp_messages`, `whatsapp_message_templates`, `whatsapp_template_versions`, `whatsapp_consent_records`, `whatsapp_suppressions`, `whatsapp_flows`, `whatsapp_flow_versions`, `whatsapp_flow_runs`, `whatsapp_webhook_events`, `whatsapp_message_status_events`, `whatsapp_campaigns`, `whatsapp_assignments`.

Phone numbers and conversation content are personal data. Encrypt sensitive values where appropriate, restrict staff access, minimize payload retention and support export/deletion. Keep provider IDs and timestamps for reconciliation.

## 7. Capability keys

`whatsapp.accounts.read`, `whatsapp.numbers.manage`, `whatsapp.templates.read`, `whatsapp.templates.create`, `whatsapp.messages.send_session`, `whatsapp.messages.send_template`, `whatsapp.messages.receive`, `whatsapp.webhooks.receive`, `whatsapp.flows.manage`, `whatsapp.analytics.read`.

## 8. UX screens

WhatsApp overview; shared inbox; conversation detail; template library/editor; flow builder; campaign audience/consent preview; delivery/quality analytics; connection/number setup; usage and billing.

## 9. Acceptance criteria

- Invalid/missing consent, opted-out recipient, suppressed contact, unapproved template, exhausted quota or disabled capability blocks send server-side.
- Duplicate webhook deliveries do not duplicate messages or flow steps.
- Webhook signature verification and replay protection are tested.
- Inbound and outbound message status is reconciled from provider events.
- Agents can take over from automation and automation cannot continue while the conversation is in human-control state unless an explicit rule allows it.
- Campaign audience preview reports eligible, excluded, suppressed and invalid recipients before launch.
- Message cost, provider result and platform usage are auditable.

## 10. Official references

- https://developers.facebook.com/documentation/business-messaging/whatsapp/overview
- https://developers.facebook.com/docs/whatsapp/business-management-api/guides/
- https://developers.facebook.com/docs/whatsapp/cloud-api/
- https://developers.facebook.com/docs/graph-api/webhooks/getting-started/webhooks-for-whatsapp/
- https://developers.facebook.com/docs/graph-api/reference/whats-app-business-account/message_templates/

Revalidate policy, template rules, messaging windows, pricing, quality signals and API version before launch.
