import { vi } from 'vitest'
import type { components } from '@autocanvas/api-client'
import { jsonResponse } from './render.tsx'

type User = components['schemas']['CurrentUserResponse']['data']
type Workspace = components['schemas']['Workspace']

/** Fictional fixtures for tests only; never shown as live data. */
export const fixtures = {
  user(overrides: Partial<User> = {}): User {
    return {
      id: '01900000-0000-7000-8000-000000000001',
      name: 'Test Person',
      email: 'test.person@example.com',
      email_verified: true,
      locale: 'en',
      timezone: 'UTC',
      two_factor_enabled: false,
      preferences: { theme_mode: 'system' },
      memberships: [],
      ...overrides,
    }
  },
  workspace(
    overrides: Partial<Workspace> & {
      roles?: string[]
      permissions?: string[]
      mfaSatisfied?: boolean
    } = {},
  ): Workspace {
    const {
      roles = ['owner'],
      permissions = ALL_PERMISSIONS,
      mfaSatisfied = true,
      ...rest
    } = overrides
    return {
      id: '01900000-0000-7000-8000-0000000000a1',
      name: 'Personal',
      slug: 'personal-abc123',
      type: 'personal',
      timezone: 'UTC',
      locale: 'en',
      currency: 'USD',
      mfa_required: false,
      organization: null,
      membership: {
        id: '01900000-0000-7000-8000-0000000000b1',
        role_keys: roles,
        permissions,
        mfa_satisfied: mfaSatisfied,
      },
      ...rest,
    }
  },
}

export const ALL_PERMISSIONS = [
  'analytics.export',
  'analytics.view',
  'audit.view',
  'automation.manage',
  'billing.manage',
  'brand.manage',
  'brand.view',
  'connection.manage',
  'content.approve',
  'content.create',
  'content.delete',
  'content.edit',
  'content.publish',
  'inbox.moderate',
  'team.manage',
  'workspace.manage',
  'workspace.view',
]
export const VIEWER_PERMISSIONS = ['analytics.view', 'brand.view', 'workspace.view']

type Handler = (request: Request, body: unknown) => Response | Promise<Response>
export type Routes = Record<string, Handler | { status?: number; body?: unknown }>

export interface MockApi {
  fetch: ReturnType<
    typeof vi.fn<(input: Request | string, init?: RequestInit) => Promise<Response>>
  >
  /** Requests made, as "METHOD /path" with parsed JSON bodies. */
  calls: { route: string; body: unknown }[]
}

/**
 * Installs a fetch stub that answers API routes ("GET /me", "POST /workspaces/:id/invitations").
 * `:param` segments match anything. Unknown routes fail loudly with 501 so tests can't pass by
 * accident. Defaults: signed-in user with one personal workspace.
 */
export function mockApi(
  routes: Routes = {},
  { signedIn = true }: { signedIn?: boolean } = {},
): MockApi {
  const user = fixtures.user()
  const workspace = fixtures.workspace()
  const defaults: Routes = {
    'GET /auth/csrf-cookie': { status: 204 },
    'GET /me': signedIn
      ? { body: { data: user } }
      : {
          status: 401,
          body: {
            error: {
              code: 'unauthenticated',
              message: 'Sign in to continue.',
              request_id: 'req_test',
            },
          },
        },
    'GET /workspaces': { body: { data: [workspace] } },
    'GET /me/notifications': {
      body: {
        data: [],
        meta: { next_cursor: null, prev_cursor: null, per_page: 20, unread_count: 0 },
      },
    },
    'GET /health/ready': { body: { status: 'ok', checks: { database: 'ok', cache: 'ok' } } },
  }
  const table = { ...defaults, ...routes }
  const calls: MockApi['calls'] = []

  const fetch = vi.fn<(input: Request | string, init?: RequestInit) => Promise<Response>>(
    async (input, init) => {
      const request =
        typeof input === 'string'
          ? new Request(new URL(input, window.location.origin), init)
          : input
      const url = new URL(request.url)
      const path = url.pathname.replace(/^\/api\/v1/, '')
      const text =
        request.method === 'GET' || request.method === 'HEAD' ? '' : await request.clone().text()
      const body: unknown = text ? JSON.parse(text) : undefined
      calls.push({ route: `${request.method} ${path}`, body })

      for (const [pattern, handler] of Object.entries(table)) {
        const [method, template] = pattern.split(' ') as [string, string]
        const regex = new RegExp(`^${template.replace(/:[^/]+/g, '[^/]+')}$`)
        if (method === request.method && regex.test(path)) {
          if (typeof handler === 'function') return handler(request, body)
          return handler.status === 204
            ? new Response(null, { status: 204 })
            : jsonResponse(handler.status ?? 200, handler.body ?? {})
        }
      }
      return jsonResponse(501, {
        error: {
          code: 'test.unmocked',
          message: `No mock for ${request.method} ${path}`,
          request_id: 'req_test',
        },
      })
    },
  )

  vi.stubGlobal('fetch', fetch)
  return { fetch, calls }
}

export function validationError(fields: Record<string, string[]>) {
  return {
    status: 422,
    body: {
      error: {
        code: 'validation_failed',
        message: 'The request contains invalid fields.',
        details: { fields },
        request_id: 'req_test',
      },
    },
  }
}
