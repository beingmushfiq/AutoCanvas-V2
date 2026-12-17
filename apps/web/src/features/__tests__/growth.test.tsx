import { screen, waitFor, within } from '@testing-library/react'
import { describe, expect, it } from 'vitest'
import type { components } from '@autocanvas/api-client'
import { expectNoA11yViolations } from '../../test/axe.ts'
import { fixtures, mockApi } from '../../test/mockApi.ts'
import { renderApp } from '../../test/render.tsx'

type Plan = components['schemas']['GrowthPlanData']

const BRAND = '01900000-0000-7000-8000-0000000000f1'
const PLAN = '01900000-0000-7000-8000-0000000000f2'
const SITE = '01900000-0000-7000-8000-0000000000f3'

const site = {
  id: SITE,
  service: 'website' as const,
  title: 'Harbour site',
  status: 'live',
  brand_id: BRAND,
  link: `/websites/${SITE}`,
}

const map = {
  services: ['social_account', 'website'],
  brands: [
    {
      id: BRAND,
      name: 'Harbour Coffee',
      channels: { social_account: [], website: [site] },
      content: 3,
    },
  ],
}

function plan(overrides: Partial<Plan> = {}): Plan {
  return {
    id: PLAN,
    name: 'Spring launch',
    brand_id: BRAND,
    goal: 'More weekday visits',
    starts_on: '2027-03-01',
    ends_on: '2027-03-31',
    status: 'planning',
    created_at: '2026-12-20T09:00:00Z',
    item_count: 1,
    items: [
      { id: 'i1', service: 'website', ref_id: SITE, note: null, state: 'ok', object: site },
      { id: 'i2', service: 'gbp_location', ref_id: 'x', note: null, state: 'hidden', object: null },
    ],
    ...overrides,
  }
}

function routes() {
  return {
    'GET /workspaces/:id/brands': {
      body: { data: [fixtures.brand({ id: BRAND, name: 'Harbour Coffee' })] },
    },
    'GET /workspaces/:id/growth/map': { body: { data: map } },
    'GET /workspaces/:id/growth/plans': { body: { data: [plan()] } },
    'GET /workspaces/:id/growth/plans/:p': { body: { data: plan() } },
    'GET /workspaces/:id/growth/candidates': {
      body: {
        data: [{ ...site, id: '01900000-0000-7000-8000-0000000000f4', title: 'Autumn site' }],
      },
    },
    'GET /workspaces/:id/growth/metrics': {
      body: {
        data: {
          days: 30,
          groups: [
            {
              service: 'content',
              metrics: [
                {
                  key: 'posts_published',
                  label: 'Posts published',
                  value: 12,
                  unit: 'posts',
                  definition: 'Posts AutoCanvas published.',
                  source: 'autocanvas',
                  comparable: true,
                },
                {
                  key: 'impressions',
                  label: 'Impressions',
                  value: 3400,
                  unit: 'impressions',
                  definition: 'As each network counts them.',
                  source: 'network',
                  comparable: false,
                },
              ],
            },
          ],
        },
      },
    },
    'GET /workspaces/:id/growth/usage': {
      body: {
        data: {
          plan: 'Free',
          entitlements: [{ key: 'brands', label: 'Brands', limit: 3, used: 1 }],
          costs: {
            month: '2026-12',
            currency: 'USD',
            placeholder: true,
            total_micros: 50000,
            lines: [
              {
                service: 'whatsapp',
                provider: 'meta',
                item: 'marketing message',
                quantity: 2,
                total_micros: 50000,
                simulated: false,
              },
            ],
          },
        },
      },
    },
  }
}

describe('growth hub', () => {
  it('explains when the hub is switched off', async () => {
    mockApi({ 'GET /workspaces': { body: { data: [fixtures.workspace({ features: [] })] } } })
    renderApp('/growth')
    expect(await screen.findByText("The Growth hub isn't switched on here")).toBeInTheDocument()
  })

  it("maps each brand's channels with links into their services", async () => {
    mockApi(routes())
    renderApp('/growth')
    const card = await screen.findByRole('region', { name: 'Harbour Coffee: Websites' })
    expect(within(card).getByRole('link', { name: 'Harbour site' })).toHaveAttribute(
      'href',
      `/websites/${SITE}`,
    )
    expect(screen.getByText('3 posts')).toBeInTheDocument()
  })

  it("shows plan items, hiding what the person can't access, and adds work by reference", async () => {
    const api = mockApi({
      ...routes(),
      'POST /workspaces/:id/growth/plans/:p/items': { status: 201, body: { data: plan() } },
    })
    const { user } = renderApp('/growth?tab=plans')
    await user.click(await screen.findByRole('button', { name: /Spring launch/ }))
    const dialog = await screen.findByRole('dialog', { name: 'Spring launch' })
    expect(within(dialog).getByText("You don't have access to this service.")).toBeInTheDocument()
    await user.selectOptions(within(dialog).getByLabelText('Service'), 'website')
    await user.selectOptions(
      await within(dialog).findByLabelText('Item'),
      '01900000-0000-7000-8000-0000000000f4',
    )
    await user.click(within(dialog).getByRole('button', { name: 'Add' }))
    await waitFor(() =>
      expect(api.calls.find((c) => c.route.endsWith('/items'))?.body).toEqual({
        service: 'website',
        ref_id: '01900000-0000-7000-8000-0000000000f4',
      }),
    )
  })

  it('shows metrics side by side with their sources and never a total', async () => {
    mockApi(routes())
    renderApp('/growth?tab=metrics')
    expect(await screen.findByText('Posts AutoCanvas published.')).toBeInTheDocument()
    expect(screen.getByText(/never added together/)).toBeInTheDocument()
    expect(screen.getByText('Network')).toBeInTheDocument()
    expect(screen.queryByText(/total/i)).toBeNull()
  })

  it('labels provider costs as estimates that are not charged', async () => {
    mockApi(routes())
    renderApp('/growth?tab=usage')
    expect(await screen.findByText(/Nothing here is charged to you/)).toBeInTheDocument()
    expect(screen.getAllByText('$0.05')).toHaveLength(2) // the line and the estimated total
    expect(screen.getByText('1 / 3')).toBeInTheDocument()
  })

  it('has no detectable accessibility violations', async () => {
    mockApi(routes())
    const { container } = renderApp('/growth')
    await screen.findByRole('region', { name: 'Harbour Coffee: Websites' })
    await expectNoA11yViolations(container)
  })
})
