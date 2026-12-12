import { createApiClient } from '@autocanvas/api-client'

/**
 * The single API client for the web app. In development Vite proxies /api to the Laravel
 * server, so the SPA and API share an origin (same-site Sanctum cookies, no CORS).
 */
export const api = createApiClient({
  baseUrl: import.meta.env.VITE_API_BASE_URL ?? `${window.location.origin}/api/v1`,
  // Resolve fetch per call (not at import) so instrumentation and tests can wrap it.
  fetch: (request: Request) => globalThis.fetch(request),
})

export interface ApiErrorBody {
  error: {
    code: string
    message: string
    details?: Record<string, unknown>
    request_id: string
  }
}

export function isApiErrorBody(value: unknown): value is ApiErrorBody {
  if (typeof value !== 'object' || value === null || !('error' in value)) return false
  const error = (value as { error: unknown }).error
  return (
    typeof error === 'object' &&
    error !== null &&
    typeof (error as Record<string, unknown>).code === 'string' &&
    typeof (error as Record<string, unknown>).request_id === 'string'
  )
}
