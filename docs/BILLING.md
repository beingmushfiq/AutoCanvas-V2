# Plans, Entitlements, Credits & Metering

## 1. Commercial model

Support individual, creator, professional, SMB, agency, enterprise and white-label customers. Commercial configuration must be data-driven; do not hard-code plan limits inside application features.

Revenue streams may include:
- recurring subscription (monthly/annual);
- usage-based AI credits and media processing;
- add-on connected accounts, seats, brands, storage or reporting;
- agency and enterprise plans;
- white-label setup/platform fee;
- optional premium integrations or support.

Prices, currencies, taxes and payment methods remain commercial configuration decisions and must be validated per country before enabling checkout.

## 2. Entitlement model

A plan grants entitlements such as max seats, organizations, brands, connected accounts per network, scheduled posts, storage, monthly AI credits, video minutes, automation runs, analytics history, API access, white-label and support tier. Add-ons can extend limits. Entitlements should be evaluated by a central service.

When a limit is reached, explain the specific limit and next action. Never silently drop content or publish beyond the entitlement.

## 3. Usage ledger

Use an append-only ledger for billable events. Each entry includes tenant, actor, service, task, provider, model, billing route, quantity/unit, estimated amount, actual amount, currency, source event ID, idempotency key, reservation/reconciliation state and timestamp.

Do not update historical usage rows in place. Corrections are compensating ledger entries. Keep monetary calculations in integer minor currency units or fixed-precision decimals; never binary floating point.

## 4. Managed AI charging

1. Estimate cost from current configured provider price metadata.
2. Check plan allowance, available credits and tenant hard budget.
3. Reserve usage with a unique idempotency key.
4. Execute the job with bounded retries.
5. Reconcile actual provider usage and media processing cost.
6. Release unused reservation or append adjustment.
7. Notify tenant when threshold/limit is reached.

Price metadata must include provider source and verification timestamp. If the price is unknown or stale, use a safe configured limit/approval path rather than showing false precision.

## 5. BYOK rules

- BYOK means the customer pays the model provider directly.
- AutoCanvas may still charge platform credits for orchestration, storage, processing or premium tools when clearly stated in plan terms.
- Store keys encrypted; do not reveal after creation; support test, rotate and delete.
- In automatic routing, prefer a valid BYOK key only when the task supports it and the customer policy allows it. Never switch to managed billing without clear authorization and budget availability.
- Show which billing route was used for each job.

## 6. Payment lifecycle

Represent customer subscription states independently from payment provider webhook states: trialing, active, past_due, grace_period, suspended, cancelled, expired. Verify webhook signatures and event IDs. Reconcile out-of-order/duplicate events. Never accept client-side payment success as proof of settlement.

Payment providers, tax handling, invoicing and local payment rails are market launch decisions. Use a payment adapter to avoid binding the core domain to one gateway.

## 7. Credits and refunds

- Credits have type, grant source, expiration policy, balance and ledger trail.
- Promotional credits are distinct from purchased credits.
- Define consumption order (e.g. expiring promotional credits first) and disclose it.
- Refunds/chargebacks create compensating billing entries and adjust entitlements per policy.
- Prevent double consumption across concurrent jobs using transactional reservations/locks.

## 8. Agency and white-label billing

A parent agency may pay for multiple client workspaces with explicitly defined sub-account entitlements. Client ownership and data export remain clear. White-label customers may receive separate domain, branding and support entitlements. Avoid hidden cross-client usage pooling unless contracted.

## 9. Billing acceptance criteria

- Duplicate AI requests do not double-charge.
- Worker failure after provider completion can reconcile without duplicate generation charges where provider identifiers permit.
- BYOK jobs never charge managed model credits unless the user explicitly authorized a separate platform fee.
- Tenant budget exhaustion blocks or queues the job according to policy.
- Subscription webhooks are signature-verified, idempotent and auditable.
- Usage export reconciles with ledger totals.

## 10. Growth-service metering

Add billable usage dimensions where commercially appropriate: WhatsApp messages by provider category/region, website projects/domains/storage/build minutes/traffic, UGC campaigns/creator collaboration/storage/payout fees, GBP locations and review-management seats, social automation executions, media processing and hosted storage. Keep provider pass-through charges distinct from AutoCanvas service fees. Show estimates and actual reconciliation; never hide Meta messaging charges, hosting usage or marketplace/payment fees inside AI credits.

Do not enable UGC escrow or creator payouts until payment provider, licensing, KYC/AML, tax and refund responsibilities are approved for the launch market.
