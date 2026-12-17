import { vi } from 'vitest'
import type { components } from '@autocanvas/api-client'
import { jsonResponse } from './render.tsx'

type User = components['schemas']['CurrentUserResponse']['data']
type Workspace = components['schemas']['Workspace']
type Brand = components['schemas']['Brand']
type ProfileVersion = components['schemas']['BrandProfileVersion']
type MediaAsset = components['schemas']['MediaAsset']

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
      allow_self_approval: true,
      organization: null,
      agency: null,
      plan: { key: 'free', name: 'Free' },
      branding: null,
      features: ['ugc', 'whatsapp', 'website', 'gbp', 'growth'],
      membership: {
        id: '01900000-0000-7000-8000-0000000000b1',
        role_keys: roles,
        permissions,
        mfa_satisfied: mfaSatisfied,
      },
      ...rest,
    }
  },
  profileVersion(overrides: Partial<ProfileVersion> = {}): ProfileVersion {
    return {
      id: 'pv-1',
      version: 1,
      status: 'draft',
      revision: 1,
      profile: {},
      change_summary: null,
      created_by: 'Test Person',
      created_at: '2026-12-13T09:00:00Z',
      approved_by: null,
      approved_at: null,
      unconfirmed_facts: 0,
      ...overrides,
    }
  },
  brand(overrides: Partial<Brand> = {}): Brand {
    return {
      id: 'b-1',
      name: 'Northwind Coffee',
      slug: 'northwind-coffee',
      description: null,
      website_url: null,
      category: 'Coffee',
      primary_locale: 'en',
      timezone: 'UTC',
      status: 'active',
      logo: null,
      approved_profile: null,
      draft_profile: fixtures.profileVersion(),
      created_at: '2026-12-13T09:00:00Z',
      ...overrides,
    }
  },
  media(overrides: Partial<MediaAsset> = {}): MediaAsset {
    return {
      id: 'm-1',
      brand_id: null,
      filename: 'photo.png',
      mime_type: 'image/png',
      size_bytes: 2048,
      width: 64,
      height: 48,
      alt_text: null,
      rights_status: 'owned',
      status: 'ready',
      failure_reason: null,
      urls: {
        original: 'https://storage.test/o',
        thumbnail: 'https://storage.test/t',
        expires_at: '2026-12-13T10:00:00Z',
      },
      created_at: '2026-12-13T09:00:00Z',
      ...overrides,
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
  'growth.manage',
  'inbox.moderate',
  'location.manage',
  'review.reply',
  'team.manage',
  'ugc.manage',
  'ugc.submit',
  'website.edit',
  'website.publish',
  'whatsapp.manage',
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
    'GET /health/ready': {
      body: { status: 'ok', checks: { database: 'ok', cache: 'ok', storage: 'ok' } },
    },
    'GET /workspaces/:id/brands': { body: { data: [] } },
    'GET /workspaces/:id/overview': {
      body: {
        data: {
          awaiting_approval: 0,
          failed_destinations: 0,
          unresolved_destinations: 0,
          connections_needing_reauthorization: 0,
          unread_conversations: null,
          upcoming: [],
        },
      },
    },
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
