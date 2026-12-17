import * as Sentry from '@sentry/react'
import type { Breadcrumb, ErrorEvent } from '@sentry/react'

/**
 * Browser error reporting over the Sentry protocol (Sentry or self-hosted GlitchTip), D-171.
 * Off unless VITE_SENTRY_DSN is set at build time. Nothing identifying the person is sent: no user,
 * cookies, headers, request bodies or query strings.
 */
const dsn = import.meta.env.VITE_SENTRY_DSN

export function initErrorReporting(): void {
  if (!dsn) return
  Sentry.init({
    dsn,
    environment: import.meta.env.VITE_SENTRY_ENVIRONMENT ?? import.meta.env.MODE,
    release: import.meta.env.VITE_RELEASE,
    tracesSampleRate: 0,
    beforeSend: scrubEvent,
    beforeBreadcrumb: scrubBreadcrumb,
  })
}

export function reportError(error: unknown): void {
  if (!dsn) return
  Sentry.captureException(error)
}

/** Drops anything that could identify a person or carry their content. */
export function scrubEvent(event: ErrorEvent): ErrorEvent {
  delete event.user
  if (event.request) {
    delete event.request.cookies
    delete event.request.headers
    delete event.request.data
    delete event.request.query_string
    if (event.request.url) event.request.url = stripQuery(event.request.url)
  }
  event.breadcrumbs = event.breadcrumbs
    ?.map(scrubBreadcrumb)
    .filter((b): b is Breadcrumb => b !== null)
  return event
}

export function scrubBreadcrumb(breadcrumb: Breadcrumb): Breadcrumb | null {
  // Typed text and console output can contain personal data.
  if (breadcrumb.category === 'ui.input' || breadcrumb.category === 'console') return null
  const data = breadcrumb.data ? { ...breadcrumb.data } : undefined
  if (data && typeof data.url === 'string') data.url = stripQuery(data.url)
  if (data) {
    delete data.body
    delete data.request_body
    delete data.response_body
  }
  return {
    ...breadcrumb,
    data,
    message: breadcrumb.message ? stripQuery(breadcrumb.message) : undefined,
  }
}

function stripQuery(value: string): string {
  return value.replace(/\?[^\s#]*/g, '')
}
