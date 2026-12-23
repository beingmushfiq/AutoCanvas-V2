import { screen, waitFor, within } from '@testing-library/react'
import { describe, expect, it } from 'vitest'
import type { components } from '@autocanvas/api-client'
import { expectNoA11yViolations } from '../../test/axe.ts'
import { fixtures, mockApi } from '../../test/mockApi.ts'
import { jsonResponse, renderApp } from '../../test/render.tsx'

type ContentItem = components['schemas']['ContentItem']
type Destination = components['schemas']['PublishingDestination']

const account = {
  id: 'acc-1',
  connection_id: 'conn-1',
  provider: 'test_network',
  account_type: 'page',
  display_name: 'Test Business Page',
  username: null,
  avatar_url: null,
  brand_id: 'b-1',
  status: 'active' as const,
  capabilities: [],
}

function content(
  overrides: Partial<ContentItem> = {},
  issues: components['schemas']['ValidationIssue'][] = [],
): ContentItem {
  return {
    id: 'c-1',
    brand_id: 'b-1',
    title: 'Launch post',
    status: 'draft',
    current_version: {
      id: 'v-2',
      version_number: 2,
      text: 'Fresh cold brew is here.',
      media: [],
      destinations: [
        {
          social_account_id: 'acc-1',
          account_name: 'Test Business Page',
          provider: 'test_network',
          text_override: null,
          issues,
        },
      ],
      change_summary: null,
      brand_profile_version: 1,
      created_by: 'Test Person',
      created_at: '2026-12-14T09:00:00Z',
    },
    versions: [
      {
        id: 'v-2',
        version_number: 2,
        created_by: 'Test Person',
        created_at: '2026-12-14T09:00:00Z',
        change_summary: null,
      },
    ],
    approvals: [],
    destinations: [],
    permissions: { edit: true, submit: true, approve: true, schedule: false, delete: true },
    created_at: '2026-12-14T09:00:00Z',
    updated_at: '2026-12-14T09:00:00Z',
    ...overrides,
  }
}

function destination(overrides: Partial<Destination> = {}): Destination {
  return {
    id: 'd-1',
    version_number: 2,
    social_account_id: 'acc-1',
    account_name: 'Test Business Page',
    provider: 'test_network',
    status: 'scheduled',
    scheduled_at: '2026-12-15T03:30:00Z',
    timezone: 'Asia/Dhaka',
    published_at: null,
    provider_url: null,
    attempts: 0,
    last_error: null,
    can_retry: false,
    can_check: false,
    ...overrides,
  }
}

const brandRoutes = {
  'GET /workspaces/:id/brands': { body: { data: [fixtures.brand()] } },
  'GET /workspaces/:id/social-accounts': { body: { data: [account] } },
}

describe('composer', () => {
  it('creates a draft for the chosen accounts and opens it', async () => {
    const api = mockApi({
      ...brandRoutes,
      'POST /workspaces/:id/content': {
        status: 201,
        body: {
          data: content({ current_version: { ...content().current_version, version_number: 1 } }),
        },
      },
      'GET /workspaces/:id/content/:cid': { body: { data: content() } },
    })
    const { user, router } = renderApp('/content/new')

    await screen.findByRole('option', { name: fixtures.brand().name })
    await user.selectOptions(screen.getByLabelText('Brand'), 'b-1')
    await user.type(screen.getByLabelText('Internal title'), 'Launch post')
    await user.type(screen.getByLabelText('Post text'), 'Fresh cold brew is here.')
    await user.click(await screen.findByRole('checkbox', { name: /Test Business Page/ }))
    expect(screen.getByText('Fresh cold brew is here.', { selector: 'p' })).toBeInTheDocument() // preview
    await user.click(screen.getByRole('button', { name: 'Save draft' }))

    await waitFor(() => expect(router.state.location.pathname).toBe('/content/c-1'))
    expect(
      api.calls.find(
        (c) => c.route === 'POST /workspaces/01900000-0000-7000-8000-0000000000a1/content',
      )?.body,
    ).toEqual({
      brand_id: 'b-1',
      title: 'Launch post',
      text: 'Fresh cold brew is here.',
      media_asset_ids: [],
      destinations: [{ social_account_id: 'acc-1', text_override: null }],
    })
  })

  it('shows what blocks each account and explains why review is unavailable', async () => {
    mockApi({
      ...brandRoutes,
      'GET /workspaces/:id/content/:cid': {
        body: {
          data: content({}, [
            {
              code: 'content.too_long',
              severity: 'error',
              message: 'Test Business Page allows at most 500 characters; this has 612.',
            },
          ]),
        },
      },
    })
    renderApp('/content/c-1')

    expect(await screen.findByText(/allows at most 500 characters/)).toBeInTheDocument()
    expect(screen.getByRole('button', { name: 'Send for review' })).toHaveAccessibleDescription(
      'Fix the problems shown for each account first',
    )
  })

  it('approves the exact version shown', async () => {
    const api = mockApi({
      ...brandRoutes,
      'GET /workspaces/:id/content/:cid': { body: { data: content({ status: 'in_review' }) } },
      'POST /workspaces/:id/content/:cid/approve': {
        body: { data: content({ status: 'approved' }) },
      },
    })
    const { user } = renderApp('/content/c-1')

    await user.click(await screen.findByRole('button', { name: 'Approve version 2' }))
    await waitFor(() => expect(api.calls.some((c) => c.route.endsWith('/approve'))).toBe(true))
    expect(api.calls.find((c) => c.route.endsWith('/approve'))?.body).toEqual({ version_id: 'v-2' })
  })

  it('asks for confirmation before publishing now, naming the accounts', async () => {
    const api = mockApi({
      ...brandRoutes,
      'GET /workspaces/:id/content/:cid': {
        body: {
          data: content({
            status: 'approved',
            permissions: { ...content().permissions, schedule: true },
          }),
        },
      },
      'POST /workspaces/:id/content/:cid/schedule': (_req, body) => {
        expect(body).toEqual({ version_id: 'v-2', publish_now: true })
        return jsonResponse(200, {
          data: content({
            status: 'published',
            destinations: [
              destination({
                status: 'published',
                published_at: '2026-12-14T09:01:00Z',
                provider_url: 'https://example.test/p/1',
              }),
            ],
          }),
        })
      },
    })
    const { user } = renderApp('/content/c-1')

    await user.click(await screen.findByRole('button', { name: 'Publish now…' }))
    const dialog = await screen.findByRole('dialog', { name: 'Publish to 1 account now?' })
    expect(within(dialog).getByText('Test Business Page')).toBeInTheDocument()
    expect(api.calls.some((c) => c.route.endsWith('/schedule'))).toBe(false)
    await user.click(within(dialog).getByRole('button', { name: 'Publish to 1 account' }))
    await waitFor(() => expect(api.calls.some((c) => c.route.endsWith('/schedule'))).toBe(true))
  })

  it('offers a status check, not a retry, when the outcome is unknown', async () => {
    mockApi({
      ...brandRoutes,
      'GET /workspaces/:id/content/:cid': {
        body: {
          data: content({
            status: 'publishing',
            destinations: [
              destination({
                status: 'unknown_outcome',
                can_check: true,
                last_error: 'The network did not confirm the post.',
              }),
            ],
          }),
        },
      },
    })
    renderApp('/content/c-1')

    expect(await screen.findByText('Outcome unknown')).toBeInTheDocument()
    expect(screen.getByRole('button', { name: 'Check status' })).toBeInTheDocument()
    expect(screen.queryByRole('button', { name: 'Retry' })).not.toBeInTheDocument()
  })

  it('has no detectable accessibility violations', async () => {
    mockApi({
      ...brandRoutes,
      'GET /workspaces/:id/content/:cid': {
        body: {
          data: content({
            status: 'approved',
            permissions: { ...content().permissions, schedule: true },
          }),
        },
      },
    })
    const { container } = renderApp('/content/c-1')
    await screen.findByRole('heading', { level: 1, name: 'Launch post' })
    await expectNoA11yViolations(container)
  })

  it('starts a reschedule from the current schedule, not from now', async () => {
    mockApi({
      ...brandRoutes,
      'GET /workspaces/:id/content/:cid': {
        body: {
          data: content({
            status: 'scheduled',
            destinations: [
              destination({ scheduled_at: '2026-12-15T03:30:00Z', timezone: 'Asia/Dhaka' }),
            ],
            permissions: { ...content().permissions, schedule: true },
          }),
        },
      },
    })
    renderApp('/content/c-1')
    // 03:30 UTC is 09:30 in Dhaka.
    expect(await screen.findByLabelText('Publish at')).toHaveValue('2026-12-15T09:30')
    expect(screen.getByLabelText('Time zone')).toHaveValue('Asia/Dhaka')
  })
})

describe('library, calendar and home', () => {
  it('lists posts with their status', async () => {
    mockApi({
      'GET /workspaces/:id/content': {
        body: {
          data: [
            {
              id: 'c-1',
              brand_id: 'b-1',
              title: 'Launch post',
              status: 'scheduled',
              current_version_number: 2,
              text_preview: 'Fresh cold brew',
              destination_count: 1,
              next_scheduled_at: '2026-12-15T03:30:00Z',
              updated_at: '2026-12-14T09:00:00Z',
            },
          ],
          meta: { next_cursor: null, prev_cursor: null, per_page: 30 },
        },
      },
    })
    renderApp('/library')
    const link = await screen.findByRole('link', { name: /Launch post/ })
    expect(link).toHaveAttribute('href', '/content/c-1')
    expect(within(link).getByText('Scheduled')).toBeInTheDocument()
  })

  it('shows scheduled posts in the list view', async () => {
    const soon = new Date(Date.now() + 2 * 60 * 60 * 1000).toISOString()
    mockApi({
      'GET /workspaces/:id/calendar': {
        body: {
          data: [
            {
              destination_id: 'd-1',
              content_id: 'c-1',
              title: 'Launch post',
              brand_id: 'b-1',
              account_name: 'Test Business Page',
              provider: 'test_network',
              status: 'scheduled',
              scheduled_at: soon,
              published_at: null,
            },
          ],
        },
      },
    })
    const { user } = renderApp('/calendar')
    await user.click(await screen.findByRole('radio', { name: 'List' }))
    const entry = await screen.findByRole('link', { name: /Launch post/ })
    expect(entry).toHaveAttribute('href', '/content/c-1')
  })

  it('shows a post going to two accounts once, naming both accounts', async () => {
    const soon = new Date(Date.now() + 2 * 60 * 60 * 1000).toISOString()
    const entry = (id: string, accountName: string) => ({
      destination_id: id,
      content_id: 'c-1',
      title: 'Launch post',
      brand_id: 'b-1',
      account_name: accountName,
      provider: 'test_network',
      status: 'scheduled' as const,
      scheduled_at: soon,
      published_at: null,
    })
    mockApi({
      'GET /workspaces/:id/calendar': {
        body: { data: [entry('d-1', 'Dhaka Roasters'), entry('d-2', 'Dhaka Roasters Café')] },
      },
    })
    const { user } = renderApp('/calendar')
    await user.click(await screen.findByRole('radio', { name: 'List' }))
    const links = await screen.findAllByRole('link', { name: /Launch post/ })
    expect(links).toHaveLength(1)
    expect(links[0]).toHaveTextContent('Dhaka Roasters, Dhaka Roasters Café')
  })

  it('puts real problems in the home attention queue', async () => {
    mockApi({
      'GET /workspaces/:id/overview': {
        body: {
          data: {
            awaiting_approval: 2,
            failed_destinations: 1,
            unresolved_destinations: 0,
            connections_needing_reauthorization: 0,
            unread_conversations: null,
            upcoming: [],
          },
        },
      },
    })
    renderApp('/home')
    expect(await screen.findByRole('link', { name: /1 post failed to publish/ })).toHaveAttribute(
      'href',
      '/calendar',
    )
    expect(
      screen.getByRole('link', { name: /2 posts are waiting for approval/ }),
    ).toBeInTheDocument()
    expect(screen.queryByText(/connections? needs? reconnecting/)).not.toBeInTheDocument()
  })
})
