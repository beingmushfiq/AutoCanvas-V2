import { screen, waitFor, within } from '@testing-library/react'
import { describe, expect, it } from 'vitest'
import type { components } from '@autocanvas/api-client'
import { expectNoA11yViolations } from '../../test/axe.ts'
import { fixtures, mockApi } from '../../test/mockApi.ts'
import { jsonResponse, renderApp } from '../../test/render.tsx'

type Conversation = components['schemas']['InboxConversationDetail']
type AccountMetric = components['schemas']['AccountMetric']

const people = {
  body: {
    data: [
      {
        id: '01900000-0000-7000-8000-000000000001',
        name: 'Test Person',
        can_approve: true,
        can_handle_inbox: true,
      },
      { id: 'u-2', name: 'Riya Editor', can_approve: true, can_handle_inbox: true },
      { id: 'u-3', name: 'Cal Contributor', can_approve: false, can_handle_inbox: false },
    ],
  },
}

function conversation(overrides: Partial<Conversation> = {}): Conversation {
  return {
    id: 'c-1',
    account: { id: 'a-1', name: 'Test Business Page', provider: 'test_network' },
    is_simulated: true,
    brand_id: 'b-1',
    author_name: 'Priya S.',
    author_handle: 'priya.s',
    preview: 'Is the cold brew available with oat milk?',
    status: 'open',
    unread: true,
    assigned_to: null,
    last_message_at: '2026-12-15T09:00:00Z',
    post: { url: 'https://example.test/p/1', excerpt: 'Three ways to keep cold brew fresh.' },
    messages: [
      {
        id: 'm-1',
        direction: 'in',
        author_name: 'Priya S.',
        body: 'Is the cold brew available with oat milk?',
        status: 'received',
        error: null,
        occurred_at: '2026-12-15T09:00:00Z',
      },
    ],
    draft: null,
    can_reply: true,
    reply_unavailable_reason: null,
    ...overrides,
  }
}

describe('inbox', () => {
  const routes = (detail: Conversation) => ({
    'GET /workspaces/:id/inbox': {
      body: {
        data: [detail],
        meta: { next_cursor: null, prev_cursor: null, per_page: 30, unread: 1 },
      },
    },
    'GET /workspaces/:id/inbox/sources': {
      body: {
        data: [
          {
            account_id: 'a-1',
            account_name: 'Test Business Page',
            provider: 'test_network',
            available: true,
            reason: null,
            last_success_at: null,
            last_error: null,
          },
          {
            account_id: 'a-2',
            account_name: 'Test Creator Profile',
            provider: 'test_network',
            available: false,
            reason: 'Reconnect and allow: comments.manage.',
            last_success_at: null,
            last_error: null,
          },
        ],
      },
    },
    'GET /workspaces/:id/inbox/:cid': { body: { data: detail } },
    'GET /workspaces/:id/people': people,
    'GET /workspaces/:id/ai/providers': { body: { data: [] } },
  })

  it("shows conversations with their source and explains accounts that can't feed the inbox", async () => {
    mockApi(routes(conversation()))
    renderApp('/inbox')

    expect(await screen.findByRole('heading', { level: 2, name: /Priya S\./ })).toBeInTheDocument()
    expect(
      screen.getByText('Test Creator Profile: Reconnect and allow: comments.manage.'),
    ).toBeInTheDocument()
    expect(screen.getAllByText('Simulated').length).toBeGreaterThan(0)
    expect(screen.getByRole('link', { name: 'Open original' })).toHaveAttribute(
      'rel',
      'noopener noreferrer',
    )
  })

  it('sends a reply only when someone presses Send', async () => {
    const api = mockApi({
      ...routes(conversation()),
      'POST /workspaces/:id/inbox/:cid/reply': (_r, body) =>
        jsonResponse(200, {
          data: conversation({
            status: 'done',
            messages: [
              ...conversation().messages,
              {
                id: 'm-2',
                direction: 'out',
                author_name: 'Test Business Page',
                body: (body as { body: string }).body,
                status: 'sent',
                error: null,
                occurred_at: '2026-12-15T09:05:00Z',
              },
            ],
          }),
        }),
    })
    const { user } = renderApp('/inbox')

    const box = await screen.findByLabelText('Your reply')
    expect(screen.getByRole('button', { name: 'Send reply' })).toHaveAttribute(
      'aria-disabled',
      'true',
    )
    await user.type(box, 'Yes, oat milk is always available!')
    await user.click(screen.getByRole('button', { name: 'Send reply' }))

    await waitFor(() =>
      expect(api.calls.find((c) => c.route.endsWith('/reply'))?.body).toEqual({
        body: 'Yes, oat milk is always available!',
      }),
    )
    expect(await screen.findByText('Yes, oat milk is always available!')).toBeInTheDocument()
  })

  it('explains an unconfirmed send and offers to retry the same text', async () => {
    mockApi(
      routes(
        conversation({
          draft: null,
          messages: [
            ...conversation().messages,
            {
              id: 'm-2',
              direction: 'out',
              author_name: 'Test Business Page',
              body: 'On it',
              status: 'unknown',
              error: 'The network did not confirm the reply.',
              occurred_at: '2026-12-15T09:05:00Z',
            },
          ],
        }),
      ),
    )
    renderApp('/inbox')

    expect(await screen.findByText(/didn’t confirm your last reply/)).toBeInTheDocument()
    expect(screen.getByRole('button', { name: 'Send the same reply again' })).toBeInTheDocument()
  })

  it('has no detectable accessibility violations', async () => {
    mockApi(routes(conversation()))
    const { container } = renderApp('/inbox')
    await screen.findByRole('heading', { level: 2, name: /Priya S\./ })
    await expectNoA11yViolations(container)
  })
})

describe('analytics', () => {
  const metric = (overrides: Partial<AccountMetric> = {}): AccountMetric => ({
    status: 'available',
    reason: null,
    summary: 300,
    captured_at: '2026-12-15T08:00:00Z',
    series: [
      { date: '2026-12-13', value: 100 },
      { date: '2026-12-14', value: 200 },
      { date: '2026-12-15', value: null },
    ],
    ...overrides,
  })
  const definitions = [
    'followers',
    'impressions',
    'engagements',
    'posts_published',
    'post_impressions',
    'post_likes',
    'post_comments',
  ].map((key) => ({
    key,
    label: key === 'impressions' ? 'Impressions' : key === 'post_likes' ? 'Likes' : key,
    description: `${key} description`,
    scope: key.startsWith('post_') ? 'post' : 'account',
    kind: key === 'followers' ? 'stock' : key.startsWith('post_') ? 'lifetime' : 'flow',
    source: key === 'posts_published' ? 'autocanvas' : 'network',
    capability: null,
    comparable: key === 'posts_published',
    version: 'v1',
  })) as components['schemas']['MetricDefinition'][]

  it('labels source, gaps and unavailable numbers, with a table view', async () => {
    mockApi({
      'GET /workspaces/:id/analytics/overview': {
        body: {
          data: {
            period: { from: '2026-12-13', to: '2026-12-15', timezone: 'UTC' },
            definitions,
            accounts: [
              {
                account: {
                  id: 'a-1',
                  name: 'Test Business Page',
                  provider: 'test_network',
                  brand_id: null,
                },
                is_simulated: true,
                last_synced_at: '2026-12-15T08:00:00Z',
                sync_error: null,
                metrics: {
                  followers: metric({
                    status: 'unavailable',
                    reason: 'Reconnect and allow: insights.read.',
                    summary: null,
                    series: [],
                  }),
                  impressions: metric(),
                  engagements: metric({ status: 'not_collected', summary: null, series: [] }),
                  posts_published: metric({ summary: 0, series: [] }),
                },
              },
            ],
          },
        },
      },
      'GET /workspaces/:id/analytics/content': { body: { data: [] } },
    })
    const { user } = renderApp('/analytics')

    const tile = await screen.findByRole('region', { name: 'Impressions' })
    expect(within(tile).getByText('300')).toBeInTheDocument()
    expect(within(tile).getByText('From the network')).toBeInTheDocument()
    expect(screen.getByText('Reconnect and allow: insights.read.')).toBeInTheDocument()
    expect(screen.getByText(/Not collected yet/)).toBeInTheDocument()
    expect(screen.getByText(/never added together/)).toBeInTheDocument()

    await user.click(within(tile).getByText('Show as table'))
    const table = within(tile).getByRole('table', { name: 'Impressions' })
    expect(within(table).getByText('Not collected')).toBeInTheDocument()
    expect(screen.getByRole('link', { name: 'Export CSV' })).toHaveAttribute(
      'href',
      expect.stringContaining('/analytics/export?from='),
    )
  })
})

describe('collaboration', () => {
  it('comments with a mention and asks a named reviewer', async () => {
    let comments: unknown[] = []
    const api = mockApi({
      'GET /workspaces/:id/brands': { body: { data: [fixtures.brand()] } },
      'GET /workspaces/:id/social-accounts': { body: { data: [] } },
      'GET /workspaces/:id/people': people,
      'GET /workspaces/:id/content/:cid': {
        body: {
          data: {
            id: 'c-1',
            brand_id: 'b-1',
            title: 'Launch post',
            status: 'draft',
            current_version: {
              id: 'v-1',
              version_number: 1,
              text: 'Hello',
              media: [],
              destinations: [],
              change_summary: null,
              brand_profile_version: 1,
              created_by: 'Test Person',
              created_at: '2026-12-15T09:00:00Z',
            },
            versions: [],
            approvals: [],
            destinations: [],
            permissions: {
              edit: true,
              submit: true,
              approve: false,
              schedule: false,
              delete: true,
            },
            created_at: '2026-12-15T09:00:00Z',
            updated_at: '2026-12-15T09:00:00Z',
          },
        },
      },
      'GET /workspaces/:id/content/:cid/comments': () => jsonResponse(200, { data: comments }),
      'POST /workspaces/:id/content/:cid/comments': (_r, body) => {
        comments = [
          {
            id: 'k-1',
            body: (body as { body: string }).body,
            version_number: 1,
            author: { id: 'u-1', name: 'Test Person' },
            mentions: [{ id: 'u-2', name: 'Riya Editor' }],
            resolved: false,
            can_resolve: true,
            can_delete: true,
            created_at: '2026-12-15T09:01:00Z',
          },
        ]
        return jsonResponse(201, { data: comments[0] })
      },
      'POST /workspaces/:id/content/:cid/submit-review': { body: { data: {} } },
    })
    const { user } = renderApp('/content/c-1')

    await user.type(await screen.findByLabelText('Add a comment'), 'Can you check the price?')
    await user.click(screen.getByRole('button', { name: '@ Mention someone' }))
    await user.click(screen.getByRole('checkbox', { name: 'Riya Editor' }))
    await user.click(screen.getByRole('button', { name: 'Comment and notify 1 person' }))
    await waitFor(() =>
      expect(api.calls.find((c) => c.route.endsWith('/comments') && c.body)?.body).toEqual({
        body: 'Can you check the price?',
        mention_ids: ['u-2'],
      }),
    )
    expect(await screen.findByText('Mentioned: Riya Editor')).toBeInTheDocument()

    const reviewer = screen.getByLabelText('Ask a reviewer')
    expect(
      within(reviewer).queryByRole('option', { name: 'Cal Contributor' }),
    ).not.toBeInTheDocument()
    expect(within(reviewer).queryByRole('option', { name: 'Test Person' })).not.toBeInTheDocument()
    await user.selectOptions(reviewer, 'u-2')
    await user.click(screen.getByRole('button', { name: 'Send for review' }))
    await waitFor(() =>
      expect(api.calls.find((c) => c.route.endsWith('/submit-review'))?.body).toEqual({
        version_id: 'v-1',
        reviewer_id: 'u-2',
      }),
    )
  })

  it('saves notification choices as they change', async () => {
    const api = mockApi({
      'GET /me/notification-preferences': {
        body: {
          data: [
            { type: 'content.mentioned', in_app: true, email: true },
            { type: 'content.approved', in_app: true, email: false },
          ],
        },
      },
      'PUT /me/notification-preferences': (_r, body) =>
        jsonResponse(200, { data: (body as { preferences: unknown[] }).preferences }),
    })
    const { user } = renderApp('/settings?tab=notifications')

    const box = await screen.findByRole('checkbox', {
      name: 'Someone mentions you in a comment: Email',
    })
    await user.click(box)
    await waitFor(() =>
      expect(api.calls.find((c) => c.route === 'PUT /me/notification-preferences')?.body).toEqual({
        preferences: [
          { type: 'content.mentioned', in_app: true, email: false },
          { type: 'content.approved', in_app: true, email: false },
        ],
      }),
    )
    await waitFor(() => expect(box).not.toBeChecked())
  })
})
