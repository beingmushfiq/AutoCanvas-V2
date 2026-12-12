# AutoCanvas — Design System & UX Specification

**Status:** Baseline design specification  
**Experience:** Social feed + professional social operations command center  
**Default landing:** Unified Feed / For You  
**Platform:** Responsive web application; native apps are a later product surface.

## 1. Design intent

AutoCanvas should feel like a calm, capable social operating system—not a crowded analytics tool and not a clone of an individual social network. It combines the immediacy of a social feed with the precision of a professional workflow application.

### Core principles

1. **One surface, many networks.** Normalize the experience while preserving platform identity, source attribution and network-specific constraints.
2. **Discovery leads to action.** Save a post, turn it into an attributed brief, create original content and move it to review/scheduling without losing context.
3. **Brand context is explicit.** The active workspace and brand remain visible. Creation and publishing show target accounts.
4. **AI is controllable.** AI actions show what will happen, which context will be used, estimated cost/credits and approval requirements.
5. **Progressive disclosure.** Keep the primary surface focused; expose advanced filters, explanations and metrics on demand.
6. **No false affordances.** Unavailable social actions explain why and provide a supported next step.
7. **Reliable states beat decorative motion.** Every screen has loading, empty, error, stale/offline, success and permission-denied states.
8. **Accessible by default.** Keyboard operation, screen-reader semantics, contrast and reduced-motion support are baseline requirements.

## 2. Visual direction

Use a light-first, neutral, editorial SaaS visual language with a restrained blue/indigo accent. Dark mode must be deliberately designed, not merely inverted. Platform colors identify networks; they are not the app-wide palette.

The following is a proposed starter palette. Validate it in design review and keep all values in centralized tokens.

| Token | Light | Dark | Use |
|---|---|---|---|
| `--canvas` | `#F6F7FA` | `#0D1118` | application background |
| `--surface` | `#FFFFFF` | `#151B25` | cards and panels |
| `--surface-raised` | `#FFFFFF` | `#1C2431` | popovers and dialogs |
| `--surface-muted` | `#EEF1F6` | `#222C3A` | grouped areas |
| `--text-primary` | `#18202B` | `#F2F5F9` | main text |
| `--text-secondary` | `#657184` | `#A8B3C3` | supporting text |
| `--border` | `#E2E6ED` | `#2D3746` | dividers and outlines |
| `--accent` | `#385CE5` | `#8AA2FF` | primary action and focus |
| `--success` | `#18865B` | `#56C596` | success |
| `--warning` | `#A96A15` | `#E8B45F` | caution |
| `--danger` | `#C13F4A` | `#F08088` | destructive/error |
| `--info` | `#2875B8` | `#76B8F0` | informational |

Color must never be the only status signal; pair it with text and/or an icon.

### Typography

- Recommended interface typeface: Geist Sans or Inter, with system sans-serif fallback.
- Use display weight only for page titles or key data, not every card.
- Numeric metrics use tabular numerals.
- Body copy targets 14–16 px desktop with 1.45–1.6 line height.
- Dense tables may use 13–14 px only where legibility remains acceptable.
- Avoid all-caps for ordinary labels.

### Spacing, shape and elevation

- 4 px base spacing scale: 4, 8, 12, 16, 20, 24, 32, 40, 48, 64.
- Primary card radius: 12–16 px; dialogs: 16–20 px; controls: 9–12 px.
- Pill radii are for chips, filters and compact toggles—not every button.
- Subtle borders are the default separation method; shadows are for floating layers.
- Avoid excessive blur, neon gradients and decorative dashboard clutter.

## 3. App shell and information architecture

### Desktop shell

- Left navigation: approximately 248 px expanded, 72 px collapsed.
- Top bar: workspace switcher, active brand selector, global search/command palette, create action, notifications, help and user menu.
- Main content: flexible width with readable maximum width for feed/editor surfaces.
- Optional contextual right panel: 300–360 px for explanation, properties, tasks or preview; dismissible.
- Preserve active workspace and brand context across navigation.

### Primary navigation

Group the full module set into collapsible areas so the 18 capabilities remain discoverable without overwhelming the sidebar:

**Home & Discover**
1. **Home** — overview, assigned tasks, approvals, failures and upcoming activity.
2. **Social Hub** — For You, Connected, Following/Sources, Discover and Saved.
3. **Discover** — topics, keywords, hashtags, creators, competitors, trends and research.

**Brand & Create**
4. **Brands** — profile, audience, identity, strategy, channels and knowledge sources.
5. **AI Studio** — brief, copy, posters, carousels, images, videos, voice and variants.
6. **UGC Studio** — creator campaigns, briefs, submissions, rights, approvals and asset handoff.
7. **Content Library** — drafts, media, templates, collections and versions.

**Publish & Engage**
8. **Calendar** — calendar, queue, bulk upload and publishing history.
9. **Inbox** — social conversations, comments, mentions, assignments and saved replies.
10. **WhatsApp** — WhatsApp Business inbox, templates, consent, flows and campaigns.
11. **Local Presence** — Google Business Profile locations, listing health, posts and media (capability/policy-gated).
12. **Reviews & Reputation** — Google review inbox, reply approval, location summaries and reputation reporting.

**Web & Growth**
13. **Websites** — website projects, page builder, CMS, SEO, forms, domains and deployments.
14. **Analytics** — overview, platform comparison, content, audience, campaign, website, WhatsApp and UGC reporting.
15. **Automation** — social/WhatsApp workflows, builder, run history, policies and limits.
16. **Advertising** — ad accounts, campaigns, creatives, spend and change history (only where supported).

**Administration**
17. **Team** — members, creator collaborators, roles, tasks, approvals and client access.
18. **Settings** — connections, capabilities, AI providers, usage, subscription, notifications, security and privacy.


### Global context rules

- Always show active workspace and brand or a clear “All brands” state.
- A connected account must never silently change the publishing target.
- Before publish/schedule, show an explicit destination summary.
- Use breadcrumbs on deep editor, campaign and settings routes.
- Hide links based on permissions, but enforce authorization on the server.

## 4. Core screen specifications

### 4.1 Home / Command Center

Purpose: show what needs attention now. Include greeting/context, quick actions (Create, Connect account, Add brand, Start campaign), attention queue (failed posts, approvals, token expiry, inbox backlog, automation exceptions), upcoming publishing preview, performance snapshot with source labels and dismissible AI recommendations. Do not show fabricated metrics; empty states invite account connection.

### 4.2 Unified Feed

Feed modes:
- **For You:** personalized ranking across authorized connected/public sources.
- **Connected:** content from connected accounts where permitted.
- **Following:** user-selected creators/pages/channels/topics where permitted.
- **Discover:** broader topic, trend and public-source discovery.
- **Saved:** posts and ideas saved by user/team.

Post card anatomy: source network and source label; creator identity and timestamp; media/caption; source-labelled metrics and capture time; capability-gated actions; Save, Share internally, Create from inspiration and Open original; optional **Why am I seeing this?** action.

Filters: platform, brand, niche, date, content format, keyword, hashtag, engagement, language, creator and source class. Saved filter sets are supported. Share filters only within authorized workspace scope.

Ranking may consider brand relevance, selected topics, creator affinity, freshness, engagement context and user feedback. Do not compare raw engagement across platforms as equivalent metrics. Explanations describe available evidence at a high level; never expose hidden chain-of-thought. If evidence is insufficient, say so.

### 4.3 Discover / Research

Search and monitor topics, keywords, hashtags, creators, competitors and public sources supported by connectors/licensed providers. Show coverage, collection time and source limitations. Trend detail includes observed period, sample size where available and confidence label. Never claim a sample is a complete census of a platform.

### 4.4 Brand Workspace

Tabs: Overview; Identity & visual system; Audience; Positioning & goals; Content pillars; Voice/personas; Products/services; Channels/accounts; Competitors/reference sources; Knowledge base; Guardrails/prohibited claims; Strategy/performance learnings.

Brand profiles are editable and versioned. AI uses the active approved version. Website/social-profile analysis must preserve source URLs and ask the user to review extracted facts before marking them authoritative.

### 4.5 AI Studio

Workflow: `Research → Idea → Strategy → Script/Copy → Creative → Review → Approval → Scheduling → Publishing`.

Flexible editor layout: left brief/context/channels/generation controls; center editable content or creative canvas; right destination variants, brand/policy checks, cost estimate, version history and comments.

Support idea/brief/copy/hashtag generation; posters, carousels, infographics and thumbnails; video scripts/scenes/captions/voice tracks; asynchronous image/video jobs; variant comparison; editable versions; source inspirations; destination-specific previews. Do not imply a provider supports editing features that it cannot perform.

### 4.6 Content Library

Search/filter by folder, collection, asset type, brand, campaign, status, owner, licensing/rights and expiry. Asset details include dimensions, duration, format, file size, alt text, derived renditions and usage references. Deletion checks dependencies and follows retention rules.

### 4.7 Calendar & Publishing

Views: month, week, day, list and queue. Drag/drop must show timezone and destination impact. A multi-account post has independent destination statuses.

Publish drawer shows selected brand/accounts, platform-specific preview, local and UTC schedule time, approval status, validation warnings, capability limits, usage estimate and explicit confirmation for immediate publish.

States: draft, in_review, changes_requested, approved, scheduled, publishing, published, partially_published, failed, cancelled, expired, needs_reauthorization. Provider acceptance is not automatically equivalent to final public publication; reconcile status.

### 4.8 Social Inbox

Unified list with platform, brand/account, conversation, unread state, assignment, age/SLA and filters. Conversation detail preserves source context. AI replies are suggestions unless an explicit authorized automation policy permits sending. Moderation actions are capability-gated.

### 4.9 Analytics

Every chart includes period, source, freshness and comparison basis. Distinguish unavailable, not collected, zero and not comparable. Date range and timezone are explicit. Exports respect workspace permissions and provenance.

### 4.10 Automation Center

Visual, accessible workflow builder with a list-based alternative. Show trigger, conditions, actions, guards, approval nodes and failure path. Display autonomy mode and permitted actions persistently. Run history shows inputs summary, policy decisions, outcomes, cost and audit links.

## 5. Components and interaction standards

Foundation components: buttons; inputs; text areas; selects/comboboxes; checkboxes/radios/switches; tabs; breadcrumbs; menus; command palette; cards; tables; metric cards; charts; dialogs/drawers/popovers/tooltips; alerts/toasts; skeletons/empty/error states; avatars/platform icons; account selectors; media previews/upload zones; timezone-aware date/time picker; feed cards; version chips; approval states; capability explanations.

Use accessible primitives and document component variants, states, keyboard behavior and examples. Destructive actions require confirmation. Long-running work becomes an async job with progress/status. Autosave shows saving/saved/error and never silently overwrites newer work. Optimistic updates are allowed only when safely reversible. Important workflow events also appear in persistent notifications/activity, not only transient toasts.

## 6. Theme behavior and motion

Theme values: `system` (default), `light`, `dark`. The theme button is a compact rounded control with a smooth state transition and accessible name. Persist user preference; explicit user choice takes precedence over organization defaults.

Motion: theme 180–240 ms; hover/focus 120–160 ms; drawer/panel 160–220 ms; page changes 150–200 ms. Avoid animating large lists or every scrolling feed card. Honor `prefers-reduced-motion`. Use CSS transitions for routine changes; a motion library is optional for complex reusable sequences.

## 7. Responsive behavior

| Range | Behavior |
|---|---|
| `< 640 px` | single column, bottom/overlay navigation, compact top bar, full-screen editor panels |
| `640–767 px` | compact tablet/mobile and simplified side panel |
| `768–1023 px` | collapsed navigation, 1–2 content columns, drawer inspector |
| `1024–1279 px` | expanded/compact navigation, optional contextual panel |
| `≥ 1280 px` | full command-center layout and optional right inspector |

At narrow widths prioritize feed, creation, approvals and inbox. Dense analytics/workflow editing may be simplified but must remain usable; no critical hover-only controls.

## 8. Accessibility requirements

Target WCAG 2.2 AA for primary journeys: keyboard operation and visible focus; logical focus order/restoration; semantic headings/landmarks/labels/live regions; compliant contrast; text/icon status indicators; captions/transcripts when available; editable image alt text; accessible chart summaries/table alternatives; reduced motion; comfortable touch targets.

## 9. Content and data states

Distinguish initial loading, background refresh, no data, filter-empty, permission-unavailable, stale data, provider outage/rate limit, partial destination success, recoverable and unrecoverable errors. Unknown metrics are not zero. Demo fixtures must be unmistakably marked and never shown as live production data.

## 10. UX acceptance checklist

- [ ] Workspace, brand and account context are always clear.
- [ ] Feed distinguishes connected and discovered sources.
- [ ] “Why am I seeing this?” is optional and evidence-based.
- [ ] Every social action is capability-gated with useful unavailable messaging.
- [ ] Create-from-inspiration records attribution and produces original content.
- [ ] AI generation shows brand, destination and cost/credit context.
- [ ] Each destination has its own preview, validation and status.
- [ ] Material edits reopen approval according to policy.
- [ ] Theme respects system preference and user override.
- [ ] Core flows work on mobile, tablet and desktop.
- [ ] Keyboard/screen-reader users can onboard, approve and schedule.
- [ ] Major modules implement loading, empty, error, stale and partial-success states.

### 4.11 Local Presence & Google Reviews

Provide a location portfolio with account/location grouping, verification state, profile completeness and sync health. Location detail tabs include profile, hours, attributes, services/products, posts, media, change history and capability/policy status. Reviews use a unified multi-location inbox with rating, unanswered, date and location filters; reply composer shows original review, AI draft, owner approval and explicit send confirmation. Display reply moderation state. When Google API use is unavailable or policy-blocked, show an honest unavailable state with a supported manual handoff; never simulate a successful update. Follow `docs/LOCAL_PRESENCE_AND_REPUTATION.md`.

### 4.12 WhatsApp Center

Provide connection onboarding for WABA and phone number, shared inbox, contact/consent panel, message composer, approved template library, flow builder, campaigns, assignments, delivery/quality analytics and cost view. Every outbound send shows eligible recipients, consent, template status, message category and estimated charge. Human takeover and opt-out controls remain visible. Follow `docs/WHATSAPP_AUTOMATION.md`.

### 4.13 Website Studio

Provide website project dashboard, discovery brief, sitemap/page tree, responsive block editor, theme/design tokens, CMS, SEO inspector, forms inbox, asset manager, preview, domain/DNS setup, deployment history, rollback and site analytics. The live site is a versioned immutable release. Follow `docs/WEBSITE_STUDIO.md`.

### 4.14 UGC Studio

Provide creator directory, campaign brief, creator applications/invitations, contract and rights center, scripts/shot lists, deliverable review, timestamped feedback, revision/approval timeline, payments/milestones and rights-expiry dashboard. A deliverable cannot be distributed unless its rights cover the requested channels, territory, duration and paid usage. Follow `docs/UGC_CREATION.md`.

### 4.15 Social Automation

Expose curated social automation recipes and a visual builder for publishing, content adaptation, listening, inbox triage, reply drafting, reporting and account-health workflows. Every recipe shows trigger, scope, action, consent needs, approval behavior, caps and failure handling. Platform actions are capability-gated; anti-spam and manipulation use cases are prohibited. Follow `docs/SOCIAL_MEDIA_AUTOMATION.md`.
