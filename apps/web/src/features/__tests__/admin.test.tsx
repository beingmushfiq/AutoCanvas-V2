import { screen, within } from '@testing-library/react'
import { describe, expect, it } from 'vitest'
import { fixtures, mockApi } from '../../test/mockApi.ts'
import { renderApp } from '../../test/render.tsx'

const operator = fixtures.user({ is_platform_operator: true, two_factor_enabled: true })

const readinessRow = (provider: string, ready: boolean) => ({
  provider,
  api_version: provider === 'meta' ? 'v27.0' : 'v26',
  code_implemented: true,
  unit_tested: true,
  contract_tested: true,
  test_account_verified: ready,
  credentials_configured: ready,
  provider_approved: ready,
  live_account_verified: false,
  production_verified: false,
})

describe('platform admin', () => {
  it('stays hidden from people who are not platform operators', async () => {
    mockApi({ 'GET /me': { body: { data: fixtures.user() } } })
    renderApp('/admin')
    expect(await screen.findByRole('heading', { name: 'Page not found' })).toBeInTheDocument()
  })

  it('shows provider status and the ad network readiness the customer page leaves out', async () => {
    mockApi({
      'GET /me': { body: { data: operator } },
      'GET /admin/health': {
        body: {
          data: {
            env: 'local',
            status: 'ok',
            checks: { database: 'ok' },
            queue: { connection: 'sync', pending: 0 },
            scheduler: { last_run_at: null, stale: false },
            failed_jobs: 0,
            counts: { workspaces: 1, users: 2, active_subscriptions: 0 },
          },
        },
      },
      'GET /admin/providers': {
        body: {
          data: [
            {
              group: 'billing',
              key: 'stripe',
              label: 'Stripe',
              status: 'awaiting_credentials',
              detail: null,
            },
          ],
        },
      },
      'GET /admin/advertising/readiness': {
        body: { data: [readinessRow('meta', true), readinessRow('google', false)] },
      },
    })
    const { user } = renderApp('/admin')

    await user.click(await screen.findByRole('tab', { name: /Providers/ }))
    expect(await screen.findByText('Stripe')).toBeInTheDocument()

    const table = await screen.findByRole('table', { name: 'Ad network readiness' })
    const meta = within(table).getByRole('row', { name: /Meta/ })
    expect(meta).toHaveTextContent('v27.0')
    expect(within(meta).getAllByText('Done')).toHaveLength(6)
    expect(within(meta).getAllByText('Not yet')).toHaveLength(2)
  })
})
