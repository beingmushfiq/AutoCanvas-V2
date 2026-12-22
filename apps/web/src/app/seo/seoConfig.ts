/**
 * Single source of truth for AutoCanvas platform SEO, AEO, GEO & JSON-LD metadata.
 * Keep values strictly factual — zero fabricated ratings, prices, or contact info.
 */

export const DEFAULT_SITE_URL = 'https://autocanvas.devcenterpoint.com'

export function getSiteUrl(): string {
  const configured =
    typeof import.meta !== 'undefined' && import.meta.env?.VITE_SITE_URL
      ? String(import.meta.env.VITE_SITE_URL).trim()
      : ''
  const raw = configured || DEFAULT_SITE_URL
  return raw.replace(/\/+$/, '')
}

export const SITE_NAME = 'AutoCanvas'
export const SITE_TITLE_DEFAULT = 'AutoCanvas — Social Media, Advertising & AI Automation Studio'
export const SITE_DESCRIPTION_DEFAULT =
  'Unified Editorial Studio OS for organic social publishing, Meta/Google/TikTok/LinkedIn advertising with financial guardrails, CRM, websites, and human-approved AI automation.'
export const SITE_GITHUB_URL = 'https://github.com/beingmushfiq/AutoCanvas-V2'
export const OG_IMAGE_PATH = '/brand/og-image.png'
export const OG_IMAGE_WIDTH = 1200
export const OG_IMAGE_HEIGHT = 630
export const OG_IMAGE_ALT =
  'AutoCanvas — One calm canvas for social media, advertising, CRM, and AI automation'
export const LAST_UPDATED_ISO = '2026-12-23'

export interface FaqEntry {
  question: string
  answer: string
}

/** Shared identically between /faq, landing page FAQ, FAQPage JSON-LD, and llms-full.txt. */
export const PLATFORM_FAQS: readonly FaqEntry[] = [
  {
    question: 'What is AutoCanvas?',
    answer:
      'AutoCanvas is a unified, tenant-isolated SaaS operating environment that brings organic social media management, cross-platform advertising (Meta, Google, TikTok, and LinkedIn), AI content creation, Website Studio, CRM, Unified Inbox, WhatsApp, reviews, and workflow automation into one calm workspace.',
  },
  {
    question: 'Does AutoCanvas hold or pool my advertising budget?',
    answer:
      'No. Customers connect their own advertiser accounts through official OAuth flows. Meta, Google, TikTok, and LinkedIn bill advertising spend directly to your advertiser account. AutoCanvas only bills for its SaaS subscription and never operates an ad wallet.',
  },
  {
    question: 'Can AI agents increase my advertising spend automatically?',
    answer:
      'No. AI optimization autonomy is configurable from Level 1 (recommendations only) through Level 4 (policy-driven). Across all four levels, server-side financial guardrails hard-block AI agents from increasing total authorized advertising spend or removing spending limits without explicit human approval.',
  },
  {
    question: 'Are metrics or connected accounts simulated in production?',
    answer:
      'No. AutoCanvas connects directly to official provider APIs and reports exact capability states such as available, awaiting credentials, or awaiting approval. Development-only fixtures and estimated creative layout previews are always explicitly labelled.',
  },
  {
    question: 'Which advertising platforms are supported?',
    answer:
      'AutoCanvas provides native workspaces and a unified campaign builder for Meta Ads (Marketing API v27.0), Google Ads (v26), TikTok Ads (Smart+ v2), and LinkedIn Ads (202611). Production operations activate only when developer app credentials, permissions, and provider approvals are granted.',
  },
  {
    question: 'Does AutoCanvas help websites rank in AI answer engines (AEO & GEO)?',
    answer:
      'Yes. Sites published through Website Studio emit clean semantic HTML, OpenGraph and Twitter/X cards, canonical links, sitemap.xml, robots.txt with AI search crawler controls, llms.txt, FAQPage and BlogPosting JSON-LD structured data, and automated pre-release SEO/AEO/GEO checks.',
  },
  {
    question: 'How does AutoCanvas isolate tenant and brand data?',
    answer:
      'Every workspace-scoped API endpoint enforces server-side RBAC permission checks and strict tenant scoping. OAuth tokens and secrets are encrypted at rest and never exposed to browser local storage. Conversion tracking hashes PII with SHA-256 only when lawful consent is recorded.',
  },
] as const

export const PLATFORM_FEATURES: readonly string[] = [
  'Unified Social Hub & Publishing Calendar',
  'Cross-Platform Advertising Suite (Meta, Google, TikTok, LinkedIn)',
  'Financial Guardrails & Human-Approved AI Autonomy (Levels 1–4)',
  'AI Content Studio with Cost Tracking & Brand Voice Grounding',
  'Canonical CRM, Unified Inbox & WhatsApp Business Desk',
  'Static-HTML Website Studio with SEO, AEO, GEO & llms.txt',
  'Local Presence, Review Approval Workflows & Reputation Reporting',
  'Multi-Tenant RBAC, Audit Logs & Operator Emergency Controls',
] as const

export function buildCanonicalUrl(path: string): string {
  const base = getSiteUrl()
  const normalized = path.startsWith('/') ? path : `/${path}`
  return normalized === '/' ? `${base}/` : `${base}${normalized}`
}

export function buildOrganizationGraph(baseUrl = getSiteUrl()): Record<string, unknown> {
  const twitter =
    typeof import.meta !== 'undefined' && import.meta.env?.VITE_TWITTER_HANDLE
      ? String(import.meta.env.VITE_TWITTER_HANDLE).trim()
      : ''
  const contactEmail =
    typeof import.meta !== 'undefined' && import.meta.env?.VITE_CONTACT_EMAIL
      ? String(import.meta.env.VITE_CONTACT_EMAIL).trim()
      : ''

  const organization: Record<string, unknown> = {
    '@type': 'Organization',
    '@id': `${baseUrl}/#organization`,
    name: SITE_NAME,
    url: `${baseUrl}/`,
    logo: `${baseUrl}/brand/pwa-512.png`,
    sameAs: [SITE_GITHUB_URL, ...(twitter ? [`https://x.com/${twitter.replace(/^@/, '')}`] : [])],
    ...(contactEmail ? { email: contactEmail } : {}),
  }

  return {
    '@context': 'https://schema.org',
    '@graph': [
      organization,
      {
        '@type': 'WebSite',
        '@id': `${baseUrl}/#website`,
        url: `${baseUrl}/`,
        name: SITE_NAME,
        description: SITE_DESCRIPTION_DEFAULT,
        publisher: { '@id': `${baseUrl}/#organization` },
      },
      {
        '@type': 'SoftwareApplication',
        '@id': `${baseUrl}/#software`,
        name: SITE_NAME,
        applicationCategory: 'BusinessApplication',
        operatingSystem: 'Web, Progressive Web App',
        url: `${baseUrl}/`,
        description: SITE_DESCRIPTION_DEFAULT,
        featureList: [...PLATFORM_FEATURES],
        publisher: { '@id': `${baseUrl}/#organization` },
      },
    ],
  }
}

export function buildFaqSchema(
  baseUrl = getSiteUrl(),
  faqs: readonly FaqEntry[] = PLATFORM_FAQS,
): Record<string, unknown> {
  return {
    '@context': 'https://schema.org',
    '@type': 'FAQPage',
    url: `${baseUrl}/faq`,
    mainEntity: faqs.map((item) => ({
      '@type': 'Question',
      name: item.question,
      acceptedAnswer: {
        '@type': 'Answer',
        text: item.answer,
      },
    })),
  }
}
