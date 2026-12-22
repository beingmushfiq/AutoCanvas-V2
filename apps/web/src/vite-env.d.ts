/// <reference types="vite/client" />
/// <reference types="vite-plugin-pwa/react" />

interface ImportMetaEnv {
  /** Override the API base URL (defaults to the same-origin /api/v1 proxy). Public value only. */
  readonly VITE_API_BASE_URL?: string
  /** Error reporting (Sentry protocol). Leave unset to send nothing. */
  readonly VITE_SENTRY_DSN?: string
  readonly VITE_SENTRY_ENVIRONMENT?: string
  /** Release identifier attached to error reports, such as the commit hash. */
  readonly VITE_RELEASE?: string
}

interface ImportMeta {
  readonly env: ImportMetaEnv
}
