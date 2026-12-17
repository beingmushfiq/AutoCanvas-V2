import type { ErrorEvent } from '@sentry/react'
import { describe, expect, it } from 'vitest'
import { scrubBreadcrumb, scrubEvent } from './errorReporting.ts'

describe('error reporting', () => {
  it('removes the person, their requests and query strings before sending', () => {
    const event = scrubEvent({
      type: undefined,
      user: { email: 'sam@example.com', id: 'u1' },
      request: {
        url: 'https://app.example.com/reviews?review=abc&token=secret',
        cookies: { session: 'x' },
        headers: { Authorization: 'Bearer x' },
        data: { text: 'private' },
        query_string: 'token=secret',
      },
      breadcrumbs: [
        { category: 'ui.input', message: 'typed something' },
        { category: 'console', message: 'console output' },
        { category: 'fetch', data: { url: '/api/v1/x?email=sam@example.com', body: '{"a":1}' } },
      ],
    } as ErrorEvent)

    expect(event.user).toBeUndefined()
    expect(event.request).toEqual({ url: 'https://app.example.com/reviews' })
    expect(event.breadcrumbs).toEqual([
      { category: 'fetch', data: { url: '/api/v1/x' }, message: undefined },
    ])
  })

  it('drops typed input and console breadcrumbs', () => {
    expect(scrubBreadcrumb({ category: 'ui.input', message: 'x' })).toBeNull()
    expect(scrubBreadcrumb({ category: 'navigation', message: '/a?b=c' })?.message).toBe('/a')
  })
})
