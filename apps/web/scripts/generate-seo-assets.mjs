import fs from 'node:fs'
import path from 'node:path'

const distDir = path.resolve(import.meta.dirname, '..', 'dist')
const siteUrl = (process.env.VITE_SITE_URL || 'https://autocanvas.devcenterpoint.com').replace(
  /\/+$/,
  '',
)
const lastMod = '2026-12-23'
const githubUrl = 'https://github.com/beingmushfiq/AutoCanvas-V2'
const ogImageUrl = `${siteUrl}/brand/og-image.png`

const faqs = [
  {
    q: 'What is AutoCanvas?',
    a: 'AutoCanvas is a unified, tenant-isolated SaaS operating environment that brings organic social media management, cross-platform advertising (Meta, Google, TikTok, and LinkedIn), AI content creation, Website Studio, CRM, Unified Inbox, WhatsApp, reviews, and workflow automation into one calm workspace.',
  },
  {
    q: 'Does AutoCanvas hold or pool my advertising budget?',
    a: 'No. Customers connect their own advertiser accounts through official OAuth flows. Meta, Google, TikTok, and LinkedIn bill advertising spend directly to your advertiser account. AutoCanvas only bills for its SaaS subscription and never operates an ad wallet.',
  },
  {
    q: 'Can AI agents increase my advertising spend automatically?',
    a: 'No. AI optimization autonomy is configurable from Level 1 (recommendations only) through Level 4 (policy-driven). Across all four levels, server-side financial guardrails hard-block AI agents from increasing total authorized advertising spend or removing spending limits without explicit human approval.',
  },
  {
    q: 'Are metrics or connected accounts simulated in production?',
    a: 'No. AutoCanvas connects directly to official provider APIs and reports exact capability states such as available, awaiting credentials, or awaiting approval. Development-only fixtures and estimated creative layout previews are always explicitly labelled.',
  },
  {
    q: 'Which advertising platforms are supported?',
    a: 'AutoCanvas provides native workspaces and a unified campaign builder for Meta Ads (Marketing API v27.0), Google Ads (v26), TikTok Ads (Smart+ v2), and LinkedIn Ads (202611). Production operations activate only when developer app credentials, permissions, and provider approvals are granted.',
  },
  {
    q: 'Does AutoCanvas help websites rank in AI answer engines (AEO & GEO)?',
    a: 'Yes. Sites published through Website Studio emit clean semantic HTML, OpenGraph and Twitter/X cards, canonical links, sitemap.xml, robots.txt with AI search crawler controls, llms.txt, FAQPage and BlogPosting JSON-LD structured data, and automated pre-release SEO/AEO/GEO checks.',
  },
  {
    q: 'How does AutoCanvas isolate tenant and brand data?',
    a: 'Every workspace-scoped API endpoint enforces server-side RBAC permission checks and strict tenant scoping. OAuth tokens and secrets are encrypted at rest and never exposed to browser local storage. Conversion tracking hashes PII with SHA-256 only when lawful consent is recorded.',
  },
]

const publicRoutes = [
  {
    route: '/',
    file: 'index.html',
    title: 'AutoCanvas — Social Media, Advertising & AI Automation Studio',
    description:
      'Unified Editorial Studio OS for organic social publishing, Meta/Google/TikTok/LinkedIn advertising with financial guardrails, CRM, websites, and human-approved AI automation.',
    changefreq: 'weekly',
    priority: '1.0',
    noscript: `<h1>AutoCanvas — One calm canvas for social, ads, CRM &amp; AI automation</h1><p>Unified, tenant-isolated SaaS platform for organic publishing, Meta/Google/TikTok/LinkedIn advertising with financial guardrails, AI Studio, Website Studio, CRM, Unified Inbox, and WhatsApp.</p><p><a href="/faq">FAQ</a> · <a href="/privacy">Privacy</a> · <a href="/terms">Terms</a> · <a href="/sign-in">Sign in</a></p>`,
  },
  {
    route: '/faq',
    file: path.join('faq', 'index.html'),
    title: 'FAQ · AutoCanvas',
    description:
      'Direct answers about AutoCanvas: supported ad platforms, financial guardrails, AI autonomy limits, AEO/GEO website output, and tenant security.',
    changefreq: 'weekly',
    priority: '0.8',
    jsonLd: {
      '@context': 'https://schema.org',
      '@type': 'FAQPage',
      url: `${siteUrl}/faq`,
      mainEntity: faqs.map((f) => ({
        '@type': 'Question',
        name: f.q,
        acceptedAnswer: { '@type': 'Answer', text: f.a },
      })),
    },
    noscript: `<h1>Frequently Asked Questions — AutoCanvas</h1>${faqs.map((f) => `<h2>${escapeHtml(f.q)}</h2><p>${escapeHtml(f.a)}</p>`).join('')}`,
  },
  {
    route: '/privacy',
    file: path.join('privacy', 'index.html'),
    title: 'Privacy & Data Handling · AutoCanvas',
    description:
      'How AutoCanvas isolates tenant data, encrypts OAuth tokens, hashes conversion PII with SHA-256 only with consent, and handles deletion workflows.',
    changefreq: 'monthly',
    priority: '0.5',
    noscript: `<h1>Privacy &amp; Data Handling — AutoCanvas</h1><p>Tenant-isolated data model, encrypted OAuth credentials, SHA-256 conversion hashing with explicit consent, and no advertising access tokens stored in browser local storage.</p>`,
  },
  {
    route: '/terms',
    file: path.join('terms', 'index.html'),
    title: 'Terms Summary · AutoCanvas',
    description:
      'Platform terms overview for AutoCanvas, including direct advertiser billing separation and human-approved AI spending guardrails.',
    changefreq: 'monthly',
    priority: '0.5',
    noscript: `<h1>Terms Summary — AutoCanvas</h1><p>External advertising expenditure is billed directly by Meta, Google, TikTok, or LinkedIn. AutoCanvas bills only for SaaS subscriptions and never operates an advertising wallet.</p>`,
  },
]

function escapeHtml(s) {
  return s
    .replace(/&/g, '&amp;')
    .replace(/</g, '&lt;')
    .replace(/>/g, '&gt;')
    .replace(/"/g, '&quot;')
}

function escapeXml(s) {
  return escapeHtml(s).replace(/'/g, '&apos;')
}

const disallowPaths = [
  '/home',
  '/admin',
  '/api/',
  '/sanctum/',
  '/settings',
  '/team',
  '/clients',
  '/billing',
  '/inbox',
  '/crm',
  '/advertising',
  '/ai-studio',
  '/calendar',
  '/library',
  '/brands',
  '/ugc-studio',
  '/whatsapp',
  '/websites',
  '/local-presence',
  '/reviews',
  '/growth',
  '/analytics',
  '/automation',
  '/notifications',
  '/social-hub',
  '/discover',
  '/content/',
  '/dev/',
]

const disallowBlock = disallowPaths.map((p) => `Disallow: ${p}`).join('\n')

const robotsTxt = [
  '# AutoCanvas robots.txt — Allow search & AI citation crawlers on public pages only.',
  'User-agent: *',
  'Allow: /',
  'Allow: /faq',
  'Allow: /privacy',
  'Allow: /terms',
  'Allow: /llms.txt',
  'Allow: /llms-full.txt',
  disallowBlock,
  '',
  'User-agent: GPTBot',
  'Allow: /',
  'Allow: /faq',
  'Allow: /llms.txt',
  'Allow: /llms-full.txt',
  disallowBlock,
  '',
  'User-agent: OAI-SearchBot',
  'Allow: /',
  'Allow: /faq',
  disallowBlock,
  '',
  'User-agent: ClaudeBot',
  'Allow: /',
  'Allow: /faq',
  'Allow: /llms.txt',
  'Allow: /llms-full.txt',
  disallowBlock,
  '',
  'User-agent: PerplexityBot',
  'Allow: /',
  'Allow: /faq',
  disallowBlock,
  '',
  `Sitemap: ${siteUrl}/sitemap.xml`,
  '',
].join('\n')

const sitemapXml = `<?xml version="1.0" encoding="UTF-8"?>
<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">
${publicRoutes
  .map((r) => {
    const loc = r.route === '/' ? `${siteUrl}/` : `${siteUrl}${r.route}`
    return `  <url>
    <loc>${escapeXml(loc)}</loc>
    <lastmod>${lastMod}</lastmod>
    <changefreq>${r.changefreq}</changefreq>
    <priority>${r.priority}</priority>
  </url>`
  })
  .join('\n')}
</urlset>
`

const llmsTxt = `# AutoCanvas

> Unified Editorial Studio OS for organic social media publishing, cross-platform advertising (Meta, Google, TikTok, LinkedIn) with financial guardrails, AI Studio, Website Studio, CRM, Unified Inbox, and WhatsApp.

Last updated: ${lastMod}
Canonical URL: ${siteUrl}/
Repository: ${githubUrl}

## Public Pages
- [Home](${siteUrl}/): Platform overview, core modules, and architectural principles.
- [FAQ](${siteUrl}/faq): Direct answers on advertising billing separation, AI autonomy guardrails, API truthfulness, AEO/GEO website output, and tenant security.
- [Privacy & Data Handling](${siteUrl}/privacy): Tenant isolation, encrypted OAuth credentials, and SHA-256 conversion hashing with consent.
- [Terms Summary](${siteUrl}/terms): Direct advertiser spend billing vs AutoCanvas SaaS subscription terms.

## Key Facts
- Zero ad wallet: Meta, Google, TikTok, and LinkedIn bill ad spend directly to the customer's advertiser account.
- AI spending safety: Server-side guardrails hard-block AI agents from increasing authorized ad spend at all autonomy levels (1–4).
- API truthfulness: Real official APIs only; awaiting credentials or approvals are shown honestly with zero fabricated metrics.
- Full reference: ${siteUrl}/llms-full.txt
`

const llmsFullTxt = `${llmsTxt}
## Core Modules
- Social Hub & Publishing Calendar: For You, Connected, Following, and Saved feeds plus approval-gated scheduling.
- Advertising Management Suite: Dedicated native workspaces (Meta Ads v27.0, Google Ads v26, TikTok Smart+ v2, LinkedIn Ads 202611), unified campaign builder with partial launch handling, Creative Studio with estimated placement previews, consented audiences, SHA-256 conversion tracking, leads synced via CrmSyncPort, dry-run automation rules, and operator readiness matrix.
- AI Studio: Brand-grounded briefs, copy, rewrites, translations, and image runs with credit tracking and provenance.
- Website Studio: Static, script-free HTML publishing with OpenGraph, Twitter/X cards, canonical links, sitemap.xml, robots.txt with AI crawler policy, llms.txt, BlogPosting & FAQPage JSON-LD, and SEO/AEO/GEO pre-release inspection.
- CRM, Unified Inbox & WhatsApp: Deterministic identity linking, pipelines, evidence-grounded briefs, and approval-gated replies.
- Local Presence & Reviews: Location health, review reply approvals, and reputation reporting.

## Frequently Asked Questions
${faqs.map((f) => `### ${f.q}\n${f.a}\n`).join('\n')}
`

fs.writeFileSync(path.join(distDir, 'robots.txt'), robotsTxt, 'utf8')
fs.writeFileSync(path.join(distDir, 'sitemap.xml'), sitemapXml, 'utf8')
fs.writeFileSync(path.join(distDir, 'llms.txt'), llmsTxt, 'utf8')
fs.writeFileSync(path.join(distDir, 'llms-full.txt'), llmsFullTxt, 'utf8')

const baseHtml = fs.readFileSync(path.join(distDir, 'index.html'), 'utf8')

for (const r of publicRoutes) {
  const canonical = r.route === '/' ? `${siteUrl}/` : `${siteUrl}${r.route}`
  let html = baseHtml
    .replace(/<title>[\s\S]*?<\/title>/, `<title>${escapeHtml(r.title)}</title>`)
    .replace(
      /<link rel="canonical" href="[^"]*"\s*\/?>/,
      `<link rel="canonical" href="${escapeHtml(canonical)}" />`,
    )
    .replace(
      /<meta\s+name="description"\s+content="[^"]*"\s*\/?>/,
      `<meta name="description" content="${escapeHtml(r.description)}" />`,
    )
    .replace(
      /<meta\s+property="og:title"\s+content="[^"]*"\s*\/?>/,
      `<meta property="og:title" content="${escapeHtml(r.title)}" />`,
    )
    .replace(
      /<meta\s+property="og:description"\s+content="[^"]*"\s*\/?>/,
      `<meta property="og:description" content="${escapeHtml(r.description)}" />`,
    )
    .replace(
      /<meta\s+property="og:url"\s+content="[^"]*"\s*\/?>/,
      `<meta property="og:url" content="${escapeHtml(canonical)}" />`,
    )
    .replace(
      /<meta\s+property="og:image"\s+content="[^"]*"\s*\/?>/,
      `<meta property="og:image" content="${escapeHtml(ogImageUrl)}" />`,
    )
    .replace(
      /<meta\s+name="twitter:title"\s+content="[^"]*"\s*\/?>/,
      `<meta name="twitter:title" content="${escapeHtml(r.title)}" />`,
    )
    .replace(
      /<meta\s+name="twitter:description"\s+content="[^"]*"\s*\/?>/,
      `<meta name="twitter:description" content="${escapeHtml(r.description)}" />`,
    )
    .replace(
      /<meta\s+name="twitter:image"\s+content="[^"]*"\s*\/?>/,
      `<meta name="twitter:image" content="${escapeHtml(ogImageUrl)}" />`,
    )

  if (r.jsonLd) {
    const ldTag = `    <script type="application/ld+json">${JSON.stringify(r.jsonLd).replace(/</g, '\\u003c')}</script>\n`
    html = html.replace('</head>', `${ldTag}  </head>`)
  }

  // Inject semantic noscript fallback so non-JS crawlers still extract clean structure.
  html = html.replace(
    '<div id="root"></div>',
    `<div id="root"></div>\n    <noscript>${r.noscript}</noscript>`,
  )

  const target = path.join(distDir, r.file)
  fs.mkdirSync(path.dirname(target), { recursive: true })
  fs.writeFileSync(target, html, 'utf8')
}

console.log(
  `Generated SEO/AEO/GEO assets for ${siteUrl}: robots.txt, sitemap.xml, llms.txt, llms-full.txt, and ${publicRoutes.length} route HTML shells.`,
)
