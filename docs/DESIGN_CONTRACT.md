# AutoCanvas design contract

Status: **approved** (23 Dec 2026); all six areas delivered. Applies to the landing page, auth pages and every
workspace screen. Written for the anti-UI-slop pass: the product should read as engineered and
finished, not as a generated demo.

## 1. Principles

1. **The content is the interface.** Posts, messages, campaigns and numbers carry the screen. Chrome,
   boxes and decoration are removed until something breaks without them.
2. **One way to do each thing.** One page frame, one header, one toolbar, one table, one empty state.
   A screen built by a new person looks like the rest because the parts leave no choice.
3. **Nothing is invented.** No sample metrics, activity or testimonials outside clearly labelled
   illustrations. A missing connection is shown as missing, with the next step.
4. **Every state is designed.** Loading, empty, error, success, disabled, read-only and "not on your
   plan" exist for every screen before it is called done.
5. **Customer language only.** API versions, environment variable names and internal hierarchies
   belong in docs or the platform admin, not on customer screens.

## 2. What the audit found

| Area | Problem |
| --- | --- |
| Page frame | Every screen picks its own width and alignment: Social Hub is a narrow centred column, Inbox a narrow left column, Home full width, Billing centred. Wide screens show large empty areas. |
| Headers | Some pages have a mono uppercase eyebrow ("HOME & DISCOVER"), some don't; actions sit at different heights. |
| Labels | Mono uppercase is used for sidebar groups, eyebrows and dates. It reads as decoration, not information. |
| Type | Instrument Serif appears in empty states ("Nothing here") inside an otherwise sans product. |
| Filters | Filters are stacked form fields with labels (Social Hub: search, two selects, saved views, button) pushing content down. Native selects in toolbars. |
| Cards | Everything is boxed; cards inside cards (Home). Borders and shadows on every block flatten the hierarchy. |
| States | System status stays on "Checking…"; route changes show a centred logo spinner; empty states are small cards floating in empty space. |
| Copy | Advertising shows env var names, pinned API versions and "Native hierarchy" to customers. Billing marks features the plan doesn't include as "0 of 0 · limit reached" in warning colour. |
| Navigation | 22 sidebar items in five groups plus a meaningless "STUDIO" footer label; workspace name truncated ("Demo Owner (per…"). |
| Landing | Off-brand indigo/fuchsia gradients, glow orbs, film grain, rotating light borders, frosted glass, mouse spotlight, pinging dot; dark while the product is light. |

## 3. Tokens

Brand stays: logo, Geist, Geist Mono, and the **Editorial Amber** accent already in
`design-system/tokens.css` (`#b45309` light, `#f59e0b` dark). Changes refine the scale.

**Colour (light; dark mirrors it)**

| Token | Value | Use |
| --- | --- | --- |
| `canvas` | `#fafaf9` | App background (unchanged) |
| `surface` | `#ffffff` | Panels, tables, popovers |
| `surface-muted` | `#f4f3f0` | Hover rows, selected nav item, toolbar wells |
| `fg` | `#0f172a` | Primary text |
| `fg-muted` | `#475569` | Secondary text |
| `fg-subtle` *(new)* | `#64748b` | Meta text, placeholders, timestamps (AA on surface) |
| `border` | `#e7e5e0` | Dividers, table rules |
| `border-strong` *(new)* | `#d6d3cc` | Inputs, focusable controls |
| `accent` | `#b45309` | Primary action highlights, focus, selected state. Never for decoration. |
| `success / warning / danger / info` | unchanged | Status only, always with an icon or label |

Removed: the landing's indigo, fuchsia and gradient palette; `--glass-bg`; the grid dot backdrop.

**Radius:** controls 6px, cards and panels 10px, dialogs 12px (from 9/14/18). Tighter corners read as
tool, not toy.

**Elevation:** resting panels use a border and **no shadow**. Shadows only on things that float:
menus, popovers, dialogs, toasts (`shadow-float`), and drag previews.

**Spacing:** 4px base. Page padding 24px (32px from 1280px wide). Gap between page sections 32px.
Panel padding 16px (20px for forms). Table rows 44px; dense lists 36px.

**Type (app):** base drops from 15px to **14px**. Scale: 12 meta · 13 secondary/table · 14 body ·
16 panel title · 20 page title (semibold, −0.01em) · 28 dashboard figures (tabular numbers).
Mono only for code, IDs, keyboard keys and figures that must align. Instrument Serif is **removed
from the app**; the landing uses Geist only.

**Motion (app):** 150ms ease-out for hover, press and popovers; 200ms for panels and dialogs. No
decorative animation. Respect reduced motion (already global).

## 4. Layout

- **One page frame.** Content fills the main area, left aligned, max width 1440px. Reading-heavy
  screens (settings, composer side panels) cap their text column at 720px inside that frame.
- **PageHeader:** title (20px), optional one-line description, actions on the right, all on one
  baseline. No eyebrow. Tabs sit directly under the header as the page's own navigation.
- **Toolbar:** one row above any list: search field on the left, compact filter menus (chips that
  open a menu), view switch and primary action on the right. Saved views live in the toolbar as a
  menu, not a form field. Filters wrap to a second row only on narrow screens.
- **Lists before cards.** Collections render as tables or dense lists with row hover and row
  actions. Cards are reserved for objects that are visually distinct (posts with media, plans).
  No cards inside cards.
- **Two-pane screens** for inbox, WhatsApp and CRM: list on the left (360px), detail on the right.

## 5. Navigation

- Sidebar 240px, collapsible to icons (already supported). Group labels in sentence case, 12px,
  `fg-subtle`, no mono, no uppercase.
- Groups: **Home** (Home, Social Hub, Discover) · **Create** (Brands, AI Studio, UGC Studio, Library)
  · **Publish** (Calendar, Inbox, WhatsApp, Reviews, Local presence) · **Grow** (Growth hub, CRM,
  Websites, Analytics, Automation, Advertising) · bottom: Team, Billing, Settings.
- Remove the "Studio" footer label. Workspace switcher shows the full name (tooltip when truncated)
  and the plan.
- Selected item: `surface-muted` fill and `fg` text; the amber bar stays as the only accent.

## 6. Components (all in `components/ui`)

| Component | Rule |
| --- | --- |
| Button | `primary` (ink), `secondary` (surface + border-strong), `ghost`, `danger`. Heights 28/32/36. One primary per view. |
| Select / filter menu | Radix menu-based; native `select` only inside forms on mobile. |
| Table | Sticky header, 44px rows, right-aligned numbers in tabular figures, row actions on hover and always on touch. |
| Badge | Neutral by default; status colours only with an icon or text. |
| EmptyState *(new, shared)* | Line icon, 16px semibold sans title, one sentence, one primary action (and an optional secondary link). Sits where the content would be, aligned to the list, not centred in a card. |
| ErrorState *(new, shared)* | What failed in plain words, a Retry action, and the request ID in small mono for support. |
| Skeleton | Matches the real layout (rows, not bars). Route loading shows the page frame with skeletons, not a centred logo. |
| PlanGate *(new, shared)* | "Not on your plan" with what it unlocks and an Upgrade action. Replaces "0 of 0 · limit reached". |
| ReadOnly notice | One line under the header when the person lacks permission, with who can change it. |

## 7. Required states per screen

Every screen is done only when these are designed and checked: **loading** (skeleton) · **empty**
(first use, with the action that fills it) · **no results** (for filters, with "clear filters") ·
**error** (retry) · **read-only** (permission) · **not on your plan** (where gated) · **success**
feedback (toast or inline) · **disabled** controls explained by a tooltip.

## 8. Copy rules

- Sentence case everywhere. Verbs on buttons ("Connect account", not "Connection").
- No API versions, env var names, provider hierarchies or internal codes on customer screens; move
  them to the platform admin's provider readiness page and to docs.
- Say what happens next: "Awaiting Meta app review — you'll be able to connect once it's approved."
- Numbers in the visitor's locale (Bangla digits in Bangla), money as ৳ / $ with no decimals unless
  needed.

## 9. Landing page

The landing page is the one place where motion leads (D-236, replacing the calm page of D-234).
The rest of the product keeps the quiet rules above.

- **Day to night.** Light hero, then the page deepens to navy (`#0b0f17`) for the product story,
  recordings and demo teaser, and returns to light for services, pricing and the FAQ. The header
  follows. Night sections use the dark theme tokens.
- **Hero.** Headline words rise in; a code-built product window plays one post's journey (idea, AI
  draft, approve, schedule, publish, reply) with phase pills and a pause button. It translates.
- **How it works.** Pinned on wide screens: four steps advance as you scroll, each showing its real
  screenshot with a highlight ring, a cursor and a toast. Phones get a plain list.
- **See it move.** Real screen recordings of the demo workspace, recorded by
  `apps/web/scripts/record-landing-clips.mjs`; they play only while on screen.
- **Demo teaser.** A looping build log and checklist beside one large "Try the live demo" button.
- Screenshots and recordings are real captures of the fictional workspace, labelled as samples.
- Lenis smooth scrolling, landing page only. Every animation has a still or instant version for
  `prefers-reduced-motion`; videos then wait for play.
- Sign-in, sign-up and recovery share one centred column with no showcase panel.

## 10. Order of work and checkpoints

1. Tokens, type scale and shared components (PageHeader, Toolbar, EmptyState, ErrorState, PlanGate,
   Skeleton rules) → **checkpoint**
2. Shell and navigation → **checkpoint**
3. Daily use: Social Hub, composer, calendar, inbox → **checkpoint**
4. Money and growth: billing, advertising, analytics, Growth hub → **checkpoint**
5. Remaining screens (brands, AI Studio, UGC, library, WhatsApp, reviews, local presence, CRM,
   websites, automation, team, settings, admin) in groups → **checkpoint each**
6. Auth pages and landing page → **checkpoint**

Each checkpoint: screenshots (desktop, mobile, dark, Bangla where relevant), `pnpm check` green,
then one commit for the approved area.

## 11. Decisions needed before starting

1. Keep the **amber** accent (what the tokens say) rather than indigo?
2. App base size **14px** (denser, Linear/Stripe-like) instead of 15px?
3. Remove **Instrument Serif** entirely?
4. Real screenshots need a **richer fictional seed** (posts, messages, a campaign, contacts) — the
   current seed workspace is mostly empty. The live demo sandbox needs the same seed. Build it as
   part of step 1?
