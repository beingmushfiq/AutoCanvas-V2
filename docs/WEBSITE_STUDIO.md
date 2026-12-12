# Website Studio & Development

**Product domain:** Website Development

## 1. Product intent

AutoCanvas expands beyond social channels into the brand's owned web presence. Website Studio supports briefs, AI-assisted site planning, visual editing, CMS operations, SEO, forms, domain connection, publishing, analytics and ongoing maintenance. It must support both self-service business owners and agency teams delivering websites for clients.

## 2. Website lifecycle

`Discovery brief → sitemap → content model → wireframe/theme → page design → content/assets → responsive QA → SEO/accessibility/security review → staging preview → approval → domain/SSL setup → deployment → analytics → maintenance`.

Every stage is versioned. A deployed site is immutable by release; changes create a new preview/release rather than mutating the live deployment in place.

## 3. Module map

- **Website projects:** multiple sites per workspace/brand/client; project brief, audience, goals, locale, industry, site type, required integrations and acceptance checklist.
- **AI site planner:** discover sitemap, suggested sections, page copy, FAQs, metadata and calls to action grounded in approved brand knowledge. User confirms generated facts.
- **Visual Studio:** responsive page/section editor, reusable design tokens, themes, component library, layout presets, asset manager, rich text, forms and preview breakpoints. Maintain semantic HTML and accessibility.
- **CMS:** pages, posts/articles, categories, media, authors, reusable content blocks, drafts, scheduled content, revisions and approvals.
- **SEO & discovery:** metadata, titles/descriptions, canonical URLs, redirects, sitemap.xml, robots.txt, structured data where valid, Open Graph, social previews, image alt text, page performance checks and Search Console integration where authorized.
- **Forms & leads:** form builder, validation, spam protection, consent text, submission inbox, assignment and export; integrate with AutoCanvas CRM/contact model only with explicit customer configuration.
- **Domains & hosting:** domain verification, DNS guidance, SSL status, custom domains, staging subdomains, deployment targets, environment variables and rollback.
- **Analytics:** privacy-aware page views/events, campaign attribution, form conversions and consent controls. Connect external analytics only through explicit account authorization.
- **Maintenance:** uptime, broken-link checks, dependency/security updates where managed, backups, content review reminders and support tasks.
- **Agency delivery:** client brief intake, milestones, reviews, change requests, approvals, handover and maintenance plan.

## 4. Build and hosting architecture

Use a provider-neutral deployment adapter. Initial supported path may be static/SSR deployment to an approved hosting provider (for example Cloudflare Pages or another selected provider), but do not hard-code a provider into the domain model. Isolate build workers, secrets, customer code and site storage. Use immutable release IDs, signed deployment webhooks, preview URLs, domain verification and rollback.

For the first implementation, prefer constrained block-based page composition and validated themes. Do not execute arbitrary user-supplied server code in the shared Laravel process. If custom code is supported, build it in isolated sandboxes with CPU/memory/time/network limits, dependency allowlists and egress controls.

## 5. Website data model

`website_projects`, `website_briefs`, `website_sitemaps`, `website_pages`, `website_page_revisions`, `website_components`, `website_themes`, `website_content_entries`, `website_domains`, `website_domain_verifications`, `website_deployments`, `website_deployment_events`, `website_redirects`, `website_forms`, `website_form_submissions`, `website_integrations`, `website_analytics_events`, `website_maintenance_tasks`.

Every entity is workspace/brand scoped. Domains are globally unique, verification tokens are secret and short-lived, form submissions are privacy-sensitive and export/delete capable.

## 6. UX screens

Website dashboard; project brief; sitemap/page tree; page builder; global styles/theme editor; CMS library; SEO inspector; forms and submissions; responsive preview; domain/DNS setup; deployment history/rollback; analytics; maintenance center; agency/client handover.

## 7. Security, privacy and compliance

- Defend the editor and publish pipeline against stored/reflected XSS, SSRF, malicious uploads, open redirects and template injection.
- Sanitize HTML/rich text and render trusted components only.
- Isolate tenant asset storage and build jobs. No user build code executes in privileged services.
- Protect forms with server-side validation, bot/rate controls and configurable consent/privacy notices.
- Provide consent management and privacy-aware analytics defaults appropriate to target market.
- Enforce TLS, domain ownership proof, safe DNS records, certificate lifecycle and rollback.
- Keep secrets and environment variables encrypted and masked.
- Make backups, export, deletion and domain handover part of client offboarding.

## 8. Acceptance criteria

- A tenant can build a site from a brief, edit pages, preview across breakpoints, submit for approval and deploy a versioned release.
- Site publishing cannot occur without domain verification/authorized staging host and successful validation.
- Rollback restores the prior known-good release and records the actor/reason.
- SEO metadata, sitemap, canonical URL, redirects and accessibility findings are inspectable before release.
- A page cannot read another tenant's assets, form submissions, environment variables or project metadata.
- Form submissions are protected against spam, injection and unauthorized access.
- Production site health and deployment outcomes are monitored.

## 9. Reference

- Cloudflare Pages API (one possible deployment adapter): https://developers.cloudflare.com/pages/configuration/api/
- WCAG 2.2: https://www.w3.org/TR/WCAG22/

Select and approve the first hosting provider, pricing model, page runtime and custom-code policy as implementation decisions before the deployment epic.
