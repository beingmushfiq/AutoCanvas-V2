/// <reference types="vite/client" />
/// <reference types="vite-plugin-pwa/react" />

interface ImportMetaEnv {
  /** Override the API base URL (defaults to the same-origin /api/v1 proxy). Public value only. */
  readonly VITE_API_BASE_URL?: string
  /** Canonical public origin for SEO, OpenGraph, sitemap.xml, robots.txt, llms.txt, and JSON-LD. */
  readonly VITE_SITE_URL?: string
  /** Optional public contact email for Organization JSON-LD (never fabricated if unset). */
  readonly VITE_CONTACT_EMAIL?: string
  /** Optional X/Twitter handle for Organization sameAs JSON-LD. */
  readonly VITE_TWITTER_HANDLE?: string
  /** Error reporting (Sentry protocol). Leave unset to send nothing. */
  readonly VITE_SENTRY_DSN?: string
  readonly VITE_SENTRY_ENVIRONMENT?: string
  /** Release identifier attached to error reports, such as the commit hash. */
  readonly VITE_RELEASE?: string
}

interface ImportMeta {
  readonly env: ImportMetaEnv
}
