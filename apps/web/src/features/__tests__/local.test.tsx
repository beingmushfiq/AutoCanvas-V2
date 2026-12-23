import { screen, waitFor } from '@testing-library/react'
import { describe, expect, it } from 'vitest'
import type { components } from '@autocanvas/api-client'
import { expectNoA11yViolations } from '../../test/axe.ts'
import { fixtures, mockApi } from '../../test/mockApi.ts'
import { renderApp } from '../../test/render.tsx'

type Overview = components['schemas']['GbpOverview']
type Review = components['schemas']['GbpReviewData']

const LOC = '01900000-0000-7000-8000-0000000000e1'
const REV = '01900000-0000-7000-8000-0000000000e2'
const DRAFT = '01900000-0000-7000-8000-0000000000e3'

const summary = {
  count: 2,
  average: 3.5,
  by_rating: { '5': 1, '4': 0, '3': 0, '2': 1, '1': 0 },
  replied: 0,
  reply_rate: 0,
  median_reply_hours: null,
}

function overview(overrides: Partial<Overview> = {}): Overview {
  return {
    policy: {
      gate: 'unresolved',
      checked_on: '2026-12-12',
      providers: ['fixture'],
      retention_days: 30,
      manage_url: 'https://business.google.com/',
    },
    connection: {
      id: 'c1',
      provider: 'fixture',
      fixture: true,
      account_name: 'Sample account (fixture data)',
      status: 'connected',
      attestation: 'I confirm…',
      attested_by: 'Ada',
      attested_at: '2026-12-18T09:00:00Z',
      last_synced_at: '2026-12-18T09:00:00Z',
    },
    capabilities: [
      { key: 'gbp.reviews.reply', label: 'Reply to reviews', available: true, reason: null },
      {
        key: 'gbp.posts.create',
        label: 'Create posts',
        available: false,
        reason: 'Not enabled: needs Google policy and endpoint validation first.',
      },
    ],
    locations: [
      {
        id: LOC,
        title: 'Sample Cafe – Riverside',
        verified: true,
        managed: true,
        brand_id: null,
        group_name: null,
        manager: null,
        profile: {
          description: 'Coffee',
          phone: '',
          website: '',
          hours: 'Daily',
          open_status: 'OPEN',
          categories: ['Cafe'],
          address: '1 River Walk',
        },
        retrieved_at: '2026-12-18T09:00:00Z',
        retention_expires_at: '2027-01-17T09:00:00Z',
        reviews: summary,
      },
    ],
    summary,
    ...overrides,
  }
}

function review(overrides: Partial<Review> = {}): Review {
  return {
    id: REV,
    location: { id: LOC, title: 'Sample Cafe – Riverside' },
    reviewer_name: 'Sample reviewer B',
    rating: 2,
    comment: 'Waited twenty minutes.',
    reviewed_at: '2026-12-15T09:00:00Z',
    provider_reply: null,
    retrieved_at: '2026-12-18T09:00:00Z',
    retention_expires_at: '2027-01-17T09:00:00Z',
    draft: null,
    sent: null,
    events: [],
    ...overrides,
  }
}

const draft = (status: 'draft' | 'approved', checks: components['schemas']['GbpCheck'][] = []) => ({
  id: DRAFT,
  text: 'Sorry for the wait.',
  status,
  checks,
  ai_generated: false,
  created_by: 'Ada',
  approved_by: status === 'approved' ? 'Ada' : null,
  approved_at: null,
  consent_by: null,
  submitted_at: null,
  moderation_state: null,
  policy_reason: null,
})

function routes(o = overview(), r = review()) {
  return {
    'GET /workspaces/:id/local-presence': { body: { data: o } },
    'GET /workspaces/:id/local-presence/reviews': { body: { data: [r] } },
    'GET /workspaces/:id/local-presence/reviews/:r': { body: { data: r } },
    'GET /workspaces/:id/ai/providers': { body: { data: [] } },
    'GET /workspaces/:id/ai/generations': { body: { data: [] } },
  }
}

describe('local presence and reviews', () => {
  it('explains when the service is switched off', async () => {
    mockApi({ 'GET /workspaces': { body: { data: [fixtures.workspace({ features: [] })] } } })
    renderApp('/reviews')
    expect(await screen.findByText("Local presence isn't switched on here")).toBeInTheDocument()
  })

  it('shows the policy gate and what is unavailable', async () => {
    mockApi(routes())
    renderApp('/local-presence')
    expect(
      await screen.findByText(/Google hasn't approved AutoCanvas for Business Profile yet/),
    ).toBeInTheDocument()
    expect(
      screen.getByText('Not enabled: needs Google policy and endpoint validation first.'),
    ).toBeInTheDocument()
    expect(screen.getByText('Sample data')).toBeInTheDocument()
  })

  it('connects only after the authorization is confirmed', async () => {
    const api = mockApi({
      ...routes(overview({ connection: null, locations: [] })),
      'POST /workspaces/:id/local-presence/connections': {
        status: 201,
        body: { data: overview().connection },
      },
    })
    const { user } = renderApp('/local-presence')
    const button = await screen.findByRole('button', { name: 'Connect the sample account' })
    expect(button).toHaveAttribute('aria-disabled', 'true')
    await user.click(screen.getByLabelText(/I confirm I am authorized/))
    await user.click(screen.getByRole('button', { name: 'Connect the sample account' }))
    await waitFor(() =>
      expect(api.calls.find((c) => c.route.endsWith('/connections'))?.body).toEqual({
        provider: 'fixture',
        attestation: true,
      }),
    )
  })

  it('blocks approval when checks fail', async () => {
    mockApi(
      routes(
        overview(),
        review({
          draft: draft('draft', [
            {
              code: 'incentive',
              severity: 'error',
              message: "Don't offer discounts, refunds or gifts in a public reply.",
            },
          ]),
        }),
      ),
    )
    renderApp(`/reviews?review=${REV}`)
    expect(
      await screen.findByText("Don't offer discounts, refunds or gifts in a public reply."),
    ).toBeInTheDocument()
  })

  it('sends an approved reply only with explicit consent', async () => {
    const api = mockApi({
      ...routes(overview(), review({ draft: draft('approved') })),
      'POST /workspaces/:id/local-presence/replies/:d/send': {
        body: { data: { ...draft('approved'), status: 'submitted' } },
      },
    })
    const { user } = renderApp(`/reviews?review=${REV}`)

    const send = await screen.findByRole('button', { name: 'Send reply' })
    expect(send).toHaveAttribute('aria-disabled', 'true')
    await user.click(screen.getByLabelText('I confirm publishing this reply on Google now'))
    await user.click(screen.getByRole('button', { name: 'Send reply' }))
    await waitFor(() =>
      expect(api.calls.find((c) => c.route.endsWith('/send'))?.body).toEqual({ consent: true }),
    )
  })

  it('saves a draft from the composer', async () => {
    const api = mockApi({
      ...routes(),
      'POST /workspaces/:id/local-presence/reviews/:r/drafts': { body: { data: draft('draft') } },
    })
    const { user } = renderApp(`/reviews?review=${REV}`)
    const panel = await screen.findByRole('textbox', { name: 'Draft reply' })
    await user.type(panel, 'Sorry for the wait.')
    await user.click(screen.getByRole('button', { name: 'Save draft' }))
    await waitFor(() =>
      expect(api.calls.find((c) => c.route.endsWith('/drafts'))?.body).toEqual({
        text: 'Sorry for the wait.',
      }),
    )
  })

  it('has no detectable accessibility violations', async () => {
    mockApi(routes())
    const { container } = renderApp(`/reviews?review=${REV}`)
    await screen.findByText('Waited twenty minutes.', { selector: 'p' })
    await expectNoA11yViolations(container)
  })
})
