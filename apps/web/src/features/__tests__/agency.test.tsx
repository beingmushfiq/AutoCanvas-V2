import { screen, waitFor, within } from '@testing-library/react'
import { describe, expect, it } from 'vitest'
import { expectNoA11yViolations } from '../../test/axe.ts'
import { fixtures, mockApi } from '../../test/mockApi.ts'
import { jsonResponse, renderApp } from '../../test/render.tsx'

const client = {
  id: '01900000-0000-7000-8000-0000000000d1',
  name: 'Client Co',
  timezone: 'UTC',
  created_at: '2026-12-15T09:00:00Z',
  usage: {
    seats: { limit: 3, used: 1 },
    brands: { limit: 2, used: 2 },
    social_accounts: { limit: 4, used: 0 },
    monthly_ai_credits: { limit: 5000, used: 120 },
  },
}
const clientsData = (clients = [client]) => ({
  body: {
    data: {
      clients,
      allowed: 10,
      ai_credits: { limit: 100000, allotted: 5000 },
      caps: { seats: 10, brands: 10, social_accounts: 30, monthly_ai_credits: 50000 },
    },
  },
})
const org = {
  'GET /workspaces': { body: { data: [fixtures.workspace({ type: 'organization' })] } },
}
const wl = (overrides = {}) => ({
  entitled: true,
  brand_name: null,
  accent_color: null,
  support_email: null,
  logo: null,
  domain: null,
  ...overrides,
})

describe('agency', () => {
  it('explains that client workspaces need the Agency plan', async () => {
    mockApi({
      ...org,
      'GET /workspaces/:id/clients': {
        body: {
          data: { clients: [], allowed: 0, ai_credits: { limit: 0, allotted: 0 }, caps: {} },
        },
      },
    })
    renderApp('/clients')
    expect(
      await screen.findByText('Client workspaces come with the Agency plan'),
    ).toBeInTheDocument()
    expect(screen.getByRole('link', { name: 'See plans' })).toHaveAttribute(
      'href',
      '/billing?tab=plans',
    )
  })

  it('creates a client workspace with explicit limits and shows what the server rejected', async () => {
    let first = true
    const api = mockApi({
      ...org,
      'GET /workspaces/:id/clients': clientsData(),
      'POST /workspaces/:id/clients': () => {
        if (first) {
          first = false
          return jsonResponse(422, {
            error: {
              code: 'validation_failed',
              message: 'Some limits are outside what your plan allows.',
              details: { fields: { 'limits.seats': ['Your plan allows up to 10 per client.'] } },
              request_id: 'r',
            },
          })
        }
        return jsonResponse(201, { data: client })
      },
    })
    const { user } = renderApp('/clients')

    const card = await screen.findByRole('region', { name: 'Client Co' })
    expect(within(card).getByText('2 of 2')).toBeInTheDocument()
    await user.click(screen.getByRole('button', { name: 'New client workspace' }))
    const dialog = await screen.findByRole('dialog', { name: 'New client workspace' })
    await user.type(within(dialog).getByLabelText('Client name'), 'Acme Bakery')
    const seats = within(dialog).getByLabelText('Team members')
    await user.clear(seats)
    await user.type(seats, '12')
    await user.click(within(dialog).getByRole('button', { name: 'Create workspace' }))
    expect(
      await within(dialog).findByText('Your plan allows up to 10 per client.'),
    ).toBeInTheDocument()

    await user.clear(seats)
    await user.type(seats, '4')
    await user.click(within(dialog).getByRole('button', { name: 'Create workspace' }))
    await waitFor(() =>
      expect(
        api.calls.filter((c) => c.route.startsWith('POST ') && c.route.endsWith('/clients')).at(-1)
          ?.body,
      ).toEqual({
        name: 'Acme Bakery',
        limits: { seats: 4, brands: 2, social_accounts: 5, monthly_ai_credits: 5000 },
      }),
    )
  })

  it('confirms before releasing a client', async () => {
    const api = mockApi({
      ...org,
      'GET /workspaces/:id/clients': clientsData(),
      'POST /workspaces/:id/clients/:cid/release': {
        body: { data: { id: client.id, name: 'Client Co', released: true } },
      },
    })
    const { user } = renderApp('/clients')

    await user.click(await screen.findByRole('button', { name: 'Release client' }))
    const dialog = await screen.findByRole('dialog', { name: 'Release Client Co?' })
    expect(within(dialog).getByText(/leaves your agency with everything in it/)).toBeInTheDocument()
    await user.click(within(dialog).getByRole('button', { name: 'Release client' }))
    await waitFor(() => expect(api.calls.some((c) => c.route.endsWith('/release'))).toBe(true))
  })

  it('saves branding and walks through domain verification', async () => {
    const api = mockApi({
      'GET /workspaces/:id/media': {
        body: { data: [], meta: { next_cursor: null, prev_cursor: null, per_page: 50 } },
      },
      'GET /workspaces/:id/white-label': { body: { data: wl() } },
      'PUT /workspaces/:id/white-label': (_r, body) =>
        jsonResponse(200, { data: wl(body as object) }),
      'PUT /workspaces/:id/white-label/domain': {
        body: {
          data: wl({
            domain: {
              name: 'app.bright.example',
              status: 'pending',
              error: null,
              record_name: '_autocanvas-verify.app.bright.example',
              record_value: 'autocanvas-verify=abc',
              checked_at: null,
              verified_at: null,
            },
          }),
        },
      },
      'POST /workspaces/:id/white-label/domain/verify': {
        body: {
          data: wl({
            domain: {
              name: 'app.bright.example',
              status: 'verified',
              error: null,
              record_name: '_autocanvas-verify.app.bright.example',
              record_value: 'autocanvas-verify=abc',
              checked_at: '2026-12-15T10:00:00Z',
              verified_at: '2026-12-15T10:00:00Z',
            },
          }),
        },
      },
    })
    const { user } = renderApp('/clients?tab=white-label')

    await user.type(await screen.findByLabelText('Brand name'), 'Bright Studio')
    const accent = screen.getByLabelText(/^Accent colour/)
    await user.clear(accent)
    await user.type(accent, '#1f4fd8')
    await user.click(screen.getByRole('button', { name: 'Save branding' }))
    await waitFor(() =>
      expect(
        api.calls.find((c) => c.route.startsWith('PUT ') && c.route.endsWith('/white-label'))?.body,
      ).toMatchObject({ brand_name: 'Bright Studio', accent_color: '#1f4fd8' }),
    )

    await user.type(screen.getByLabelText('Domain'), 'app.bright.example')
    await user.click(screen.getByRole('button', { name: 'Add domain' }))
    await waitFor(() =>
      expect(api.calls.some((c) => c.route.endsWith('/white-label/domain'))).toBe(true),
    )
    expect(await screen.findByText('_autocanvas-verify.app.bright.example')).toBeInTheDocument()
    expect(screen.getByText('autocanvas-verify=abc')).toBeInTheDocument()
    await user.click(screen.getByRole('button', { name: 'Check DNS' }))
    expect(await screen.findByText('Verified')).toBeInTheDocument()
  })

  it("shows a client workspace in its agency's branding", async () => {
    const workspace = fixtures.workspace({
      type: 'client',
      agency: { id: 'a1', name: 'Bright Agency' },
      branding: {
        name: 'Bright Studio',
        logo_url: null,
        accent_color: '#1f4fd8',
        support_email: null,
        domain: null,
        source: 'agency',
      },
    })
    mockApi({ 'GET /workspaces': { body: { data: [workspace] } } })
    renderApp('/home')

    await waitFor(() => expect(document.documentElement.dataset.brandAccent).toBe(''))
    expect(document.documentElement.style.getPropertyValue('--brand-accent')).toBe('#1f4fd8')
    expect((await screen.findAllByText('Bright Studio')).length).toBeGreaterThan(0)
  })

  it('points personal workspaces to an organization workspace', async () => {
    mockApi()
    renderApp('/clients')
    expect(
      await screen.findByText('Client workspaces live under an organization'),
    ).toBeInTheDocument()
  })

  it('has no detectable accessibility violations', async () => {
    mockApi({ ...org, 'GET /workspaces/:id/clients': clientsData() })
    const { container } = renderApp('/clients')
    await screen.findByRole('region', { name: 'Client Co' })
    await expectNoA11yViolations(container)
  })
})
