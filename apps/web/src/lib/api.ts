import { createApiClient } from '@autocanvas/api-client'
import { readCookie } from './cookies.ts'

const baseUrl = import.meta.env.VITE_API_BASE_URL ?? `${window.location.origin}/api/v1`

const IDEMPOTENT_METHODS = new Set(['GET', 'HEAD', 'OPTIONS'])

/**
 * Fetch with a small retry on *network-level* failures (a thrown TypeError, e.g. a
 * connection reset), never on HTTP error responses — those are real answers the app
 * must surface. Only idempotent methods are retried, so no request is ever applied
 * twice. This keeps the SPA resilient to transient connection resets, including the
 * single-threaded PHP dev server, which resets a concurrent connection instead of
 * queuing it rather than returning a response.
 */
async function resilientFetch(request: Request): Promise<Response> {
  const maxAttempts = IDEMPOTENT_METHODS.has(request.method) ? 3 : 1
  let lastError: unknown
  for (let attempt = 1; attempt <= maxAttempts; attempt += 1) {
    try {
      return await globalThis.fetch(request.clone())
    } catch (error) {
      lastError = error
      if (attempt === maxAttempts) break
      await new Promise((resolve) => setTimeout(resolve, 100 * attempt))
    }
  }
  throw lastError
}

/**
 * The single API client for the web app. In development Vite proxies /api to the Laravel
 * server, so the SPA and API share an origin (same-site Sanctum cookies, no CORS).
 */
export const api = createApiClient({
  baseUrl,
  // Resolve fetch per call (not at import) so instrumentation and tests can wrap it.
  fetch: resilientFetch,
})

let csrfRequest: Promise<void> | null = null

/** Sanctum CSRF: fetch the XSRF-TOKEN cookie once, then echo it on every state-changing call. */
async function ensureCsrfCookie(): Promise<void> {
  if (readCookie('XSRF-TOKEN')) return
  csrfRequest ??= globalThis
    .fetch(`${baseUrl}/auth/csrf-cookie`, {
      credentials: 'include',
      headers: { Accept: 'application/json' },
    })
    .then(() => undefined)
    .finally(() => {
      csrfRequest = null
    })
  await csrfRequest
}

api.use({
  async onRequest({ request }) {
    request.headers.set('Accept', 'application/json')
    request.headers.set('X-Requested-With', 'XMLHttpRequest')
    if (!['GET', 'HEAD', 'OPTIONS'].includes(request.method)) {
      await ensureCsrfCookie()
      const token = readCookie('XSRF-TOKEN')
      if (token) request.headers.set('X-XSRF-TOKEN', token)
    }
    return request
  },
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

/** A failed API call, carrying the standard envelope's code, message and request reference. */
export class ApiError extends Error {
  readonly status: number
  readonly code: string
  readonly requestId: string | undefined
  readonly details: Record<string, unknown>

  constructor(status: number, body: unknown) {
    const envelope = isApiErrorBody(body) ? body.error : undefined
    super(envelope?.message ?? 'Something went wrong. Try again.')
    this.name = 'ApiError'
    this.status = status
    this.code = envelope?.code ?? (status === 0 ? 'network_error' : 'http_error')
    this.requestId = envelope?.request_id
    this.details = envelope?.details ?? {}
  }

  /** Validation messages per field, from details.fields on 422 responses. */
  get fieldErrors(): Record<string, string[]> {
    const fields = this.details.fields
    return typeof fields === 'object' && fields !== null ? (fields as Record<string, string[]>) : {}
  }
}

/**
 * Unwraps an openapi-fetch result: returns data, or throws ApiError so TanStack Query and
 * forms can handle failures uniformly.
 */
export function unwrap<T>(result: { data?: T; error?: unknown; response: Response }): T {
  if (result.response.ok) return result.data as T
  throw new ApiError(result.response.status, result.error)
}
