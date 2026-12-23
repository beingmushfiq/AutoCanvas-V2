import { screen, waitFor, within } from '@testing-library/react'
import { describe, expect, it } from 'vitest'
import type { components } from '@autocanvas/api-client'
import { expectNoA11yViolations } from '../../test/axe.ts'
import { fixtures, mockApi } from '../../test/mockApi.ts'
import { jsonResponse, renderApp } from '../../test/render.tsx'

type FeedItem = components['schemas']['FeedItem']

const now = new Date().toISOString()

function item(overrides: Partial<FeedItem> = {}): FeedItem {
  return {
    id: 'f-1',
    source: {
      id: 's-1',
      kind: 'rss',
      title: 'Coffee Trade News',
      provider: 'rss',
      freshness: 'fresh',
    },
    source_type: 'followed_source',
    authorization_basis: 'A public feed published for readers',
    is_simulated: false,
    author_name: 'Sam Writer',
    title: 'Cold brew sales keep climbing',
    text_excerpt: 'Cold brew is booming.',
    canonical_url: 'https://news.example.org/cold-brew',
    content_format: 'article',
    language: 'en',
    topics: ['coffee'],
    metrics: [],
    fields_collected: ['title', 'summary', 'link'],
    published_at: now,
    collected_at: now,
    saved: false,
    my_feedback: [],
    available_actions: ['open_original', 'feedback', 'save', 'create_from'],
    rank: { score: 0.6, features: { freshness: 1, brand: 0.5, topics: 0, affinity: 0.5 } },
    ...overrides,
  }
}

function page(items: FeedItem[], coverage = { sources: 2, connected: 1, followed: 1, failing: 0 }) {
  return {
    body: {
      data: items,
      meta: { next_cursor: null, has_more: false, ranking_version: 'v1', coverage },
    },
  }
}

describe('social hub', () => {
  it('shows each post with its source and a safe link to the original', async () => {
    mockApi({
      'GET /workspaces/:id/feed': page([
        item(),
        item({
          id: 'f-2',
          title: null,
          text_excerpt:
            'Behind the counter this morning: dialling in a new single-origin espresso. #coffee',
          source: {
            id: 's-2',
            kind: 'connected_account',
            title: 'Test Business Page',
            provider: 'test_network',
            freshness: 'fresh',
          },
          is_simulated: true,
          metrics: [
            {
              key: 'likes',
              value: 142,
              captured_at: now,
              definition: 'Likes reported by the Test Network (simulated)',
            },
          ],
        }),
      ]),
    })
    renderApp('/social-hub')

    const first = await screen.findByRole('article', { name: 'Cold brew sales keep climbing' })
    expect(within(first).getByText('Coffee Trade News')).toBeInTheDocument()
    expect(within(first).getByRole('link', { name: 'Open original' })).toHaveAttribute(
      'rel',
      'noopener noreferrer',
    )
    expect(
      screen.getByText(/Collecting from 2 sources \(1 connected, 1 followed\)\./),
    ).toBeInTheDocument()

    const connected = screen.getByRole('article', { name: /Behind the counter/ })
    expect(within(connected).getByText('Simulated')).toBeInTheDocument()
    expect(within(connected).getByText(/142 likes/)).toBeInTheDocument()
  })

  it('explains why a post is shown', async () => {
    mockApi({
      'GET /workspaces/:id/feed': page([item()]),
      'GET /workspaces/:id/feed/:fid/explanation': {
        body: {
          data: {
            feed_item_id: 'f-1',
            ranking_version: 'v1',
            reasons: [
              'It mentions “cold brew” from Northwind Coffee’s brand profile.',
              'It comes from a feed your workspace follows: Coffee Trade News.',
            ],
            sufficient_evidence: true,
            features: [
              { key: 'freshness', value: 0.9, weight: 0.35 },
              { key: 'brand', value: 0.5, weight: 0.25 },
              { key: 'topics', value: 0, weight: 0.2 },
              { key: 'affinity', value: 0.5, weight: 0.2 },
            ],
            score: 0.54,
          },
        },
      },
    })
    const { user } = renderApp('/social-hub')

    await user.click(await screen.findByRole('button', { name: 'Why am I seeing this?' }))
    const dialog = await screen.findByRole('dialog', { name: 'Why am I seeing this?' })
    expect(await within(dialog).findByText(/mentions “cold brew”/)).toBeInTheDocument()
    expect(within(dialog).getByText(/Engagement numbers aren’t used/)).toBeInTheDocument()
  })

  it('hides a post with feedback', async () => {
    const api = mockApi({
      'GET /workspaces/:id/feed': page([item()]),
      'POST /workspaces/:id/feed/:fid/feedback': { status: 204 },
    })
    const { user } = renderApp('/social-hub')

    await user.click(
      await screen.findByRole('button', { name: 'More actions for Cold brew sales keep climbing' }),
    )
    await user.click(await screen.findByRole('menuitem', { name: 'Hide this post' }))
    await waitFor(() =>
      expect(api.calls.find((c) => c.route.endsWith('/feedback'))?.body).toEqual({ type: 'hide' }),
    )
    expect(await screen.findByText(/Post hidden/)).toBeInTheDocument()
  })

  it('starts a post from a feed item, keeping attribution', async () => {
    mockApi({
      'GET /workspaces/:id/feed': page([item()]),
      'GET /workspaces/:id/brands': { body: { data: [fixtures.brand()] } },
      'GET /workspaces/:id/social-accounts': { body: { data: [] } },
    })
    const { user, router } = renderApp('/social-hub')

    await user.click(await screen.findByRole('button', { name: 'Create from this' }))
    await waitFor(() => expect(router.state.location.pathname).toBe('/content/new'))
    expect(await screen.findByLabelText('Internal title')).toHaveValue(
      'Idea: Cold brew sales keep climbing',
    )
    expect(screen.getByLabelText('Post text')).toHaveValue(
      '\n\nInspired by Coffee Trade News: https://news.example.org/cold-brew',
    )
  })

  it('guides people to add a first source and shows why a feed was refused', async () => {
    const api = mockApi({
      'GET /workspaces/:id/feed': page([], { sources: 0, connected: 0, followed: 0, failing: 0 }),
      'GET /workspaces/:id/feed-sources': { body: { data: [] } },
      'POST /workspaces/:id/feed-sources': () =>
        jsonResponse(422, {
          error: {
            code: 'feed.fetch_failed',
            message:
              'That address points to a private or internal network, which AutoCanvas can’t read.',
            details: { reason: 'blocked_address' },
            request_id: 'req_1',
          },
        }),
    })
    const { user } = renderApp('/social-hub')

    await user.click(await screen.findByRole('button', { name: 'Follow a feed' }))
    const dialog = await screen.findByRole('dialog', { name: 'Feed sources' })
    await user.type(
      within(dialog).getByLabelText('Feed or website address'),
      'http://10.0.0.1/feed',
    )
    await user.click(within(dialog).getByRole('button', { name: 'Follow' }))

    expect(await within(dialog).findByText(/private or internal network/)).toBeInTheDocument()
    expect(api.calls.find((c) => c.route.endsWith('/feed-sources') && c.body)?.body).toEqual({
      url: 'http://10.0.0.1/feed',
      brand_id: null,
    })
  })

  it('has no detectable accessibility violations', async () => {
    mockApi({
      'GET /workspaces/:id/feed': page([
        item(),
        item({ id: 'f-2', title: 'Second post', saved: true }),
      ]),
    })
    const { container } = renderApp('/social-hub')
    await screen.findByRole('article', { name: 'Second post' })
    await expectNoA11yViolations(container)
  })
})

describe('discover', () => {
  it('labels topics as a sample of collected posts', async () => {
    mockApi({
      'GET /workspaces/:id/discover/topics': {
        body: {
          data: [{ topic: 'coffee', items: 12, sources: 3 }],
          meta: { days: 7, items_examined: 40, sources: 3, truncated: false },
        },
      },
    })
    renderApp('/discover')

    expect(await screen.findByRole('link', { name: /#coffee/ })).toHaveAttribute(
      'href',
      '/social-hub?q=coffee',
    )
    expect(screen.getByText(/a sample, not everything published/)).toBeInTheDocument()
  })
})
