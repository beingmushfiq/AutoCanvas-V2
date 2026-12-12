# Local Presence & Reputation Management

**Product domains:** Google Business Profile Management; Google Review Management  
**Status:** Product scope approved; Google API access and policy path are release gates.

## 1. Outcomes

Enable a verified business or its authorized agency to manage local business presence, multiple locations, profile accuracy, updates and customer reviews from AutoCanvas. The experience must be transparent about Google-owned data, API coverage, account eligibility and moderation state.

## 2. Module map

- **Location portfolio:** connect Google accounts; discover and select authorized Business Profile accounts/locations; group locations; assign locations to a brand, organization and responsible manager.
- **Profile management:** view/edit supported business name, primary/additional categories, description, address/service area, phone, website, regular/special hours, attributes, services, menus/products where supported, opening status and photos.
- **Posts and updates:** draft local updates, offers, events and calls to action where the applicable API supports them; preview, approve and submit; reconcile provider state.
- **Media:** upload/select profile photos and cover/media assets subject to type, size, ownership and provider constraints.
- **Location health:** completeness checklist, verification status, pending edits, sync freshness and actionable warnings. Do not imply a Google ranking guarantee.
- **Review inbox:** list/search reviews across authorized verified locations; filter by location, rating, unanswered status, date and sentiment; summarize review themes; draft replies; approve and submit; verify provider moderation state.
- **Reputation analytics:** rating/review count trends, response coverage and time-to-reply based only on available, attributable data. Do not claim review sentiment represents all customers.
- **Notifications:** subscribe to supported location/review notifications only after the relevant API and Pub/Sub setup has been approved and verified.

## 3. Google Business Profile integration policy gate

Google Business Profile API access is not a normal self-serve OAuth integration. Current prerequisites include a Google Cloud project and organization account, an active verified profile managed for 60+ days, a business website, and approved API access. Access must be applied for and confirmed before production capability is enabled.

**Critical third-party policy constraint:** Google's current Business Profile API policies say that third-party tools must not give agencies/end-clients indirect programmatic access to the tool provider's own GBP API project. The policies also state that automatic/programmatic use by agencies/end-clients requires their own Business Profile project, while separately prohibiting a tool provider from requiring end-clients to apply for supplemental projects. They require users to manually sign in for their use of the APIs and prohibit automatic changes (including review replies/listing edits) without prior specific and express consent. This creates a material SaaS design/compliance dependency. Before enabling client-side programmatic management or automated GBP workflows, obtain written guidance from Google or an applicable authorized partner program. Do not attempt to work around the policy with a proxy API, browser automation, shared credentials or hidden service account.

Until the compliant access path is confirmed:
- keep GBP functionality behind a server-side feature flag and capability registry;
- permit only capabilities confirmed by the approved Google project and documented use case;
- where an API action is not permitted/available, provide draft, checklist, export or an explicit link to the Google Business Profile UI rather than simulating a successful update;
- disable Autopilot for GBP actions; require direct user initiation and explicit consent even for supported operations;
- do not require an end-client to create a supplemental Google project as an improvised workaround;
- provide a fast disassociation and access-revocation process when a client leaves.

## 4. Google Review Management specifics

The Google Business Profile Reviews API `v1alpha` currently supports listing and getting reviews, searching across multiple locations, retrieving review summaries, updating owner replies and deleting owner replies. Reviews and replies are available only for verified locations. Because the API is alpha, isolate it behind an adapter and expect schema/behavior changes. Review replies are moderated; read the review again to confirm `PENDING`, `APPROVED` or `REJECTED`, and capture provider policy-violation state where returned.

Reply workflow:

`New review detected → classify/triage → draft reply → policy/PII/claim check → owner approval (default) → explicit send consent → updateReply → reread state → log moderation state → notify owner`.

Do not make review gating, fake reviews, incentivized positive reviews, rating manipulation, suppression of negative feedback or review purchasing available. Review-request campaigns must be neutral and must not ask only happy customers to leave a public review. Keep the original review and generated reply separate; an AI draft is never a public response until the approved action is executed.

## 5. UX screens

- Local Presence overview: locations map/list, verification and sync state, changes needing attention.
- Location detail: profile, hours, attributes, services, posts, photos and edit history.
- Review inbox: grouped by location with sentiment/rating filters, response SLA and assignment.
- Reply composer: original review, AI draft, source/context, tone, approval and explicit submit state.
- Policy/capability panel: API approval, scopes, account eligibility, unsupported actions and last verification.

## 6. Data model additions

`business_locations`, `business_location_groups`, `business_profile_connections`, `business_profile_snapshots` (only if retention terms allow), `business_profile_change_requests`, `business_profile_posts`, `business_profile_media`, `business_reviews`, `business_review_replies`, `business_review_events`, `location_sync_runs`, `provider_policy_attestations`.

All Google-sourced content fields carry provider resource ID, source timestamp, retrieval timestamp, permitted-use metadata, retention expiry and deletion status. Apply Google's data storage restriction: where limited temporary storage is permitted, retain securely for no more than 30 calendar days and do not manipulate or aggregate the stored API content contrary to policy. Confirm every persisted field against current terms before implementation.

## 7. API capability keys

`gbp.accounts.read`, `gbp.locations.read`, `gbp.locations.update`, `gbp.locations.media.manage`, `gbp.posts.create`, `gbp.posts.update`, `gbp.reviews.read`, `gbp.reviews.search`, `gbp.reviews.summary.read`, `gbp.reviews.reply`, `gbp.reviews.reply.delete`, `gbp.notifications.subscribe`.

Capabilities must be disabled until API access, scope, verified location, consent and policy gates are satisfied. A provider's endpoint existing does not mean AutoCanvas is authorized to expose it.

## 8. Acceptance criteria

- Location access is restricted to an authenticated, authorized owner/manager/agency relationship.
- Unverified locations never show fabricated reviews or summary values.
- Review reply is a separate draft/approval/send action with explicit user consent and moderation-state reconciliation.
- Google API content is stored only under an approved retention policy; limited permitted temporary cache has an enforced maximum TTL of 30 days.
- A client can revoke/disassociate the integration and regain control; access is relinquished within the required policy window.
- Unsupported or policy-blocked operations are visibly unavailable and cannot be triggered through the API or an automation workflow.
- No Google endorsement/partnership is implied; required attribution and branding rules are respected.

## 9. Official references

- https://developers.google.com/my-business/content/policies
- https://developers.google.com/my-business/content/prereqs
- https://developers.google.com/my-business/content/reviews-api
- https://developers.google.com/my-business/content/latest-updates
- https://developers.google.com/my-business/content/limits

**Verification note (12 Dec 2026):** Reviews API `v1alpha` announced 8 Dec 2026; prerequisites page last updated 9 Dec 2026; policies page last updated 9 Dec 2026. Re-check before each release.
