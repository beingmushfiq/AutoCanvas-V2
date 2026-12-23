import { screen, waitFor, within } from '@testing-library/react'
import { describe, expect, it } from 'vitest'
import type { components } from '@autocanvas/api-client'
import { expectNoA11yViolations } from '../../test/axe.ts'
import { mockApi } from '../../test/mockApi.ts'
import { jsonResponse, renderApp } from '../../test/render.tsx'

type Overview = components['responses']['BillingOverview']['content']['application/json']['data']

function overview(overrides: Partial<Overview> = {}): Overview {
  return {
    plan: { key: 'free', name: 'Free' },
    managed_by: null,
    subscription: null,
    entitlements: [
      { key: 'brands', label: 'Brands', limit: 3, used: 3 },
      { key: 'social_accounts', label: 'Connected accounts', limit: 6, used: 2 },
      { key: 'monthly_ai_credits', label: 'AI credits per month', limit: 2500, used: null },
      { key: 'white_label', label: 'White-label branding and domain', limit: false, used: null },
      { key: 'ad_accounts', label: 'Connected advertiser accounts', limit: 0, used: 0 },
      { key: 'ad_history_days', label: 'Advertising reporting history', limit: 365, used: 0 },
    ],
    credits: { balance: 12000, monthly_allowance: 2500, allowance_left: 2000, purchased: 10000 },
    can_manage: true,
    gateway: { key: 'simulated', simulated: true },
    ...overrides,
  }
}

const plans = {
  currency: 'USD',
  labels: [
    { key: 'seats', label: 'Team members' },
    { key: 'brands', label: 'Brands' },
    { key: 'white_label', label: 'White-label branding and domain' },
  ],
  credit_packs: [
    {
      key: 'credits-10k',
      name: '10,000 AI credits',
      credits: 10000,
      price: 1000,
      placeholder: true,
    },
  ],
  plans: [
    {
      key: 'free',
      name: 'Free',
      description: 'Try it.',
      placeholder: true,
      prices: { month: 0, year: 0 },
      currency: 'USD',
      entitlements: { seats: 5, brands: 3 },
      current: true,
    },
    {
      key: 'pro',
      name: 'Pro',
      description: 'For teams.',
      placeholder: true,
      prices: { month: 4900, year: 49000 },
      currency: 'USD',
      entitlements: { seats: 15, brands: 15 },
      current: false,
    },
  ],
}

const base = { 'GET /workspaces/:id/billing/plans': { body: { data: plans } } }

describe('billing', () => {
  it('shows the plan, each limit with its use, and both kinds of credit', async () => {
    mockApi({ ...base, 'GET /workspaces/:id/billing': { body: { data: overview() } } })
    renderApp('/billing')

    expect(await screen.findByText('Free')).toBeInTheDocument()
    expect(screen.getByText(/3 of 3/)).toHaveTextContent('limit reached')
    expect(screen.getByText('2 of 6')).toBeInTheDocument()
    // Features the plan doesn't include say so, instead of "0 of 0 · limit reached".
    expect(screen.getAllByText('Not on your plan')).toHaveLength(2)
    expect(screen.queryByText(/0 of 0/)).not.toBeInTheDocument()
    // A history length reads as days, never as something used up ("0 of 365").
    expect(screen.getByText('365 days')).toBeInTheDocument()
    expect(screen.getByText('12,000')).toBeInTheDocument()
    expect(screen.getByText('2,000 of 2,500')).toBeInTheDocument()
    expect(screen.getByText(/never expire/)).toBeInTheDocument()
  })

  it('starts checkout and pays on the simulated gateway, which is what changes the plan', async () => {
    const api = mockApi({
      ...base,
      'GET /workspaces/:id/billing': { body: { data: overview() } },
      'POST /workspaces/:id/billing/checkout': () =>
        jsonResponse(200, {
          data: {
            url: `${window.location.origin}/billing/checkout/01900000-0000-7000-8000-0000000000c1`,
          },
        }),
      'GET /workspaces/:id/billing/simulated/checkout/:sid': {
        body: {
          data: {
            id: 'c1',
            kind: 'subscription',
            status: 'open',
            description: 'Pro plan, billed yearly',
            amount: 49000,
            currency: 'USD',
          },
        },
      },
      'POST /workspaces/:id/billing/simulated/checkout/:sid/complete': (_r, body) =>
        jsonResponse(200, {
          data: { status: (body as { outcome: string }).outcome === 'pay' ? 'completed' : 'open' },
        }),
    })
    const { user, router } = renderApp('/billing?tab=plans')

    await user.click(await screen.findByRole('radio', { name: 'Yearly' }))
    const pro = await screen.findByRole('region', { name: 'Pro' })
    expect(within(pro).getByText('Placeholder')).toBeInTheDocument()
    await user.click(within(pro).getByRole('button', { name: 'Choose Pro' }))
    await waitFor(() =>
      expect(api.calls.find((c) => c.route.endsWith('/billing/checkout'))?.body).toEqual({
        plan: 'pro',
        interval: 'year',
        currency: 'USD',
      }),
    )

    expect(await screen.findByText('Pro plan, billed yearly')).toBeInTheDocument()
    expect(screen.getByText(/Nothing is charged/)).toBeInTheDocument()
    await user.click(screen.getByRole('button', { name: 'Simulate a declined card' }))
    expect(await screen.findByText(/card was declined/)).toBeInTheDocument()
    await user.click(screen.getByRole('button', { name: 'Pay (simulated)' }))
    await waitFor(() => expect(router.state.location.search).toBe('?checkout=done'))
    expect(await screen.findByText(/as soon as the payment provider confirms/)).toBeInTheDocument()
  })

  it('warns during a grace period and confirms before cancelling', async () => {
    const api = mockApi({
      ...base,
      'GET /workspaces/:id/billing': {
        body: {
          data: overview({
            plan: { key: 'pro', name: 'Pro' },
            subscription: {
              status: 'grace_period',
              plan_key: 'pro',
              interval: 'month',
              current_period_end: '2027-01-15T00:00:00Z',
              cancel_at_period_end: false,
              grace_ends_at: '2026-12-22T00:00:00Z',
              gateway: 'simulated',
            },
          }),
        },
      },
      'POST /workspaces/:id/billing/subscription/cancel': { body: { data: overview() } },
    })
    const { user } = renderApp('/billing')

    expect(await screen.findByText(/last payment failed/)).toBeInTheDocument()
    expect(screen.getByText('Payment failed')).toBeInTheDocument()
    await user.click(screen.getByRole('button', { name: 'Cancel subscription' }))
    const dialog = await screen.findByRole('dialog', { name: 'Cancel the subscription?' })
    expect(api.calls.some((c) => c.route.endsWith('/cancel'))).toBe(false)
    await user.click(within(dialog).getByRole('button', { name: 'Cancel subscription' }))
    await waitFor(() =>
      expect(api.calls.some((c) => c.route.endsWith('/subscription/cancel'))).toBe(true),
    )
  })

  it('tells client workspaces their agency handles billing', async () => {
    mockApi({
      ...base,
      'GET /workspaces/:id/billing': {
        body: {
          data: overview({
            managed_by: { id: 'a1', name: 'Bright Agency' },
            can_manage: false,
            plan: { key: 'client', name: 'client workspace' },
          }),
        },
      },
    })
    renderApp('/billing')

    expect(await screen.findByText(/managed and billed by Bright Agency/)).toBeInTheDocument()
    expect(screen.queryByRole('tab', { name: 'Plans' })).not.toBeInTheDocument()
    expect(screen.queryByRole('tab', { name: 'Invoices' })).not.toBeInTheDocument()
  })

  it('links a reached limit to the plans', async () => {
    mockApi({
      ...base,
      'GET /workspaces/:id/brands': { body: { data: [] } },
      'POST /workspaces/:id/brands': () =>
        jsonResponse(402, {
          error: {
            code: 'plan.limit_reached',
            message:
              'The Free plan includes 3 brands (Brands), and this workspace has 3. Archive a brand or upgrade the plan to add another.',
            details: { entitlement: 'brands', limit: 3, used: 3, plan: 'free' },
            request_id: 'req_1',
          },
        }),
    })
    const { user } = renderApp('/brands')

    await user.click((await screen.findAllByRole('button', { name: 'Add brand' }))[0]!)
    const dialog = await screen.findByRole('dialog', { name: 'Add a brand' })
    await user.type(within(dialog).getByLabelText('Brand name'), 'Fourth')
    await user.click(within(dialog).getByRole('button', { name: 'Add brand' }))
    const alert = await screen.findByRole('alert')
    expect(alert).toHaveTextContent('Archive a brand or upgrade the plan')
    expect(within(alert).getByRole('link', { name: 'See plans' })).toHaveAttribute(
      'href',
      '/billing?tab=plans',
    )
  })

  it('has no detectable accessibility violations', async () => {
    mockApi({ ...base, 'GET /workspaces/:id/billing': { body: { data: overview() } } })
    const { container } = renderApp('/billing')
    await screen.findByText('12,000')
    await expectNoA11yViolations(container)
  })
})
