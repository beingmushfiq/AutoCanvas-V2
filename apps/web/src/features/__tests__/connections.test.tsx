import { screen, waitFor, within } from '@testing-library/react'
import { describe, expect, it, vi } from 'vitest'
import type { components } from '@autocanvas/api-client'
import { browser } from '../../lib/browser.ts'
import { expectNoA11yViolations } from '../../test/axe.ts'
import { fixtures, mockApi, VIEWER_PERMISSIONS } from '../../test/mockApi.ts'
import { renderApp } from '../../test/render.tsx'

type Connection = components['schemas']['Connection']
const ws = fixtures.workspace().id

const providers = [
  {
    key: 'test_network',
    name: 'AutoCanvas Test Network',
    description: 'A simulated network.',
    is_test: true,
    availability: 'available',
    unavailable_reason: null,
    scopes: [{ scope: 'posts.write', reason: 'Publish the content you approve.' }],
    capability_keys: [],
  },
  {
    key: 'facebook',
    name: 'Facebook Pages',
    description: '',
    is_test: false,
    availability: 'app_review_required',
    unavailable_reason:
      'Facebook Pages needs an approved developer app before accounts can be connected.',
    scopes: [],
    capability_keys: [],
  },
]

function connection(overrides: Partial<Connection> = {}): Connection {
  return {
    id: 'c-1',
    provider: 'test_network',
    provider_name: 'AutoCanvas Test Network',
    is_test: true,
    display_name: 'Test Network user (full)',
    status: 'active',
    scopes: ['posts.write'],
    connected_by: 'Test Person',
    connected_at: '2026-12-13T09:00:00Z',
    token_expires_at: '2026-12-13T10:00:00Z',
    last_validated_at: '2026-12-13T09:00:00Z',
    last_error: null,
    accounts: [
      {
        id: 'a-1',
        connection_id: 'c-1',
        provider: 'test_network',
        account_type: 'business',
        display_name: 'Test Business Page',
        username: 'test.business',
        avatar_url: null,
        brand_id: null,
        status: 'active',
        capabilities: [
          {
            key: 'content.publish.image',
            status: 'available',
            reason: null,
            required_scopes: ['posts.write'],
            checked_at: '2026-12-13T09:00:00Z',
          },
          {
            key: 'content.publish.video',
            status: 'approval_required',
            reason: 'Video publishing needs separate app review by the network.',
            required_scopes: ['posts.write'],
            checked_at: '2026-12-13T09:00:00Z',
          },
        ],
      },
    ],
    ...overrides,
  }
}

const routes = (connections: Connection[] = []) => ({
  'GET /workspaces/:id/integrations/providers': { body: { data: providers } },
  'GET /workspaces/:id/connections': { body: { data: connections } },
})

describe('connections settings', () => {
  it('connects only through available providers, showing requested permissions first', async () => {
    const go = vi.spyOn(browser, 'go').mockImplementation(() => {})
    const api = mockApi({
      ...routes(),
      'POST /workspaces/:id/integrations/:p/authorize': {
        body: {
          authorization_url: 'http://localhost:5173/dev/test-network/consent?state=s',
          expires_at: '2026-12-13T10:00:00Z',
        },
      },
    })
    const { user } = renderApp('/settings?tab=connections')

    expect(await screen.findByText('No accounts connected')).toBeInTheDocument()
    const facebook = screen.getByRole('button', { name: 'Not available yet' })
    expect(facebook).toHaveAttribute('aria-disabled', 'true')
    expect(facebook).toHaveAccessibleDescription(
      'Facebook Pages needs an approved developer app before accounts can be connected.',
    )

    await user.click(screen.getByRole('button', { name: 'Connect' }))
    const dialog = await screen.findByRole('dialog', { name: 'Connect AutoCanvas Test Network' })
    expect(within(dialog).getByText(/simulated network for development/)).toBeInTheDocument()
    expect(within(dialog).getByText('Publish the content you approve.')).toBeInTheDocument()
    await user.click(
      within(dialog).getByRole('button', { name: 'Continue to AutoCanvas Test Network' }),
    )

    await waitFor(() =>
      expect(go).toHaveBeenCalledWith('http://localhost:5173/dev/test-network/consent?state=s'),
    )
    expect(
      api.calls.find(
        (c) => c.route === `POST /workspaces/${ws}/integrations/test_network/authorize`,
      )?.body,
    ).toEqual({ brand_id: null })
  })

  it("shows each account's capabilities with reasons, and the connection outcome", async () => {
    mockApi(routes([connection()]))
    renderApp('/settings?tab=connections&connected=test_network')

    expect(
      await screen.findByText('Account connected. Check its permissions below.'),
    ).toBeInTheDocument()
    const card = await screen.findByRole('region', { name: 'Test Network user (full)' })
    expect(within(card).getByText('Publish images')).toBeInTheDocument()
    expect(within(card).getByText('Needs network approval')).toBeInTheDocument()
    expect(
      within(card).getByText('Video publishing needs separate app review by the network.'),
    ).toBeInTheDocument()
  })

  it('explains failed connection attempts', async () => {
    mockApi(routes())
    renderApp('/settings?tab=connections&connection_error=access_denied')
    expect(
      await screen.findByText(
        'The connection was cancelled at the network. Nothing was connected.',
      ),
    ).toBeInTheDocument()
  })

  it('offers reconnection when access was revoked', async () => {
    mockApi(routes([connection({ status: 'needs_reauthorization' })]))
    renderApp('/settings?tab=connections')
    expect(await screen.findByText('Needs reconnecting')).toBeInTheDocument()
    expect(screen.getByRole('button', { name: 'Reconnect' })).toBeInTheDocument()
    expect(screen.queryByRole('button', { name: 'Re-check permissions' })).not.toBeInTheDocument()
  })

  it('disconnects after confirmation and assigns accounts to brands', async () => {
    const api = mockApi({
      ...routes([connection()]),
      'GET /workspaces/:id/brands': { body: { data: [fixtures.brand()] } },
      'DELETE /workspaces/:id/connections/:c': { status: 204 },
      'PATCH /workspaces/:id/social-accounts/:a': { body: { data: connection().accounts[0] } },
    })
    const { user } = renderApp('/settings?tab=connections')

    await user.selectOptions(await screen.findByLabelText('Brand for Test Business Page'), 'b-1')
    await waitFor(() =>
      expect(
        api.calls.find((c) => c.route === `PATCH /workspaces/${ws}/social-accounts/a-1`)?.body,
      ).toEqual({ brand_id: 'b-1' }),
    )

    await user.click(screen.getByRole('button', { name: 'Disconnect' }))
    const dialog = await screen.findByRole('dialog', {
      name: 'Disconnect Test Network user (full)?',
    })
    await user.click(within(dialog).getByRole('button', { name: 'Disconnect' }))
    await waitFor(() =>
      expect(api.calls.some((c) => c.route === `DELETE /workspaces/${ws}/connections/c-1`)).toBe(
        true,
      ),
    )
  })

  it('is read-only without connection.manage', async () => {
    mockApi({
      ...routes([connection()]),
      'GET /workspaces': {
        body: {
          data: [fixtures.workspace({ roles: ['viewer'], permissions: VIEWER_PERMISSIONS })],
        },
      },
    })
    renderApp('/settings?tab=connections')

    expect(await screen.findByRole('button', { name: 'Connect' })).toHaveAccessibleDescription(
      'You need permission to manage connections in this workspace.',
    )
    expect(screen.getByLabelText('Brand for Test Business Page')).toBeDisabled()
    expect(screen.queryByRole('button', { name: 'Disconnect' })).not.toBeInTheDocument()
  })

  it('has no detectable accessibility violations', async () => {
    mockApi(routes([connection()]))
    renderApp('/settings?tab=connections')
    await screen.findByText('Publish images')
    await expectNoA11yViolations(document.body, { scope: 'page' })
  }, 30_000)
})

describe('test network consent page', () => {
  const query = (redirect: string) =>
    `?state=st4te&code_challenge=ch4llenge&code_challenge_method=S256&redirect_uri=${encodeURIComponent(redirect)}`
  const callback = 'http://localhost:3000/api/v1/oauth/test_network/callback'

  it('is clearly labelled and returns the chosen scenario with the PKCE challenge', async () => {
    const go = vi.spyOn(browser, 'go').mockImplementation(() => {})
    mockApi({}, { signedIn: false })
    const { user } = renderApp(`/dev/test-network/consent${query(callback)}`)

    expect(await screen.findByText(/This is not a real social network/)).toBeInTheDocument()
    await user.click(screen.getByLabelText('Has a personal profile'))
    await user.click(screen.getByRole('button', { name: 'Allow access' }))

    expect(go).toHaveBeenCalledWith(`${callback}?state=st4te&code=tn.personal.ch4llenge`)
  })

  it('passes a cancellation back as access_denied', async () => {
    const go = vi.spyOn(browser, 'go').mockImplementation(() => {})
    mockApi({}, { signedIn: false })
    const { user } = renderApp(`/dev/test-network/consent${query(callback)}`)

    await user.click(await screen.findByRole('button', { name: 'Cancel' }))
    expect(go).toHaveBeenCalledWith(`${callback}?state=st4te&error=access_denied`)
  })

  it("refuses to redirect anywhere except this app's callback", async () => {
    const go = vi.spyOn(browser, 'go').mockImplementation(() => {})
    mockApi({}, { signedIn: false })
    renderApp(`/dev/test-network/consent${query('https://evil.example/steal')}`)

    expect(await screen.findByText(/doesn't point back to AutoCanvas/)).toBeInTheDocument()
    expect(screen.queryByRole('button', { name: 'Allow access' })).not.toBeInTheDocument()
    expect(go).not.toHaveBeenCalled()
  })
})

describe('home', () => {
  it('links Connect account to the Connections settings', async () => {
    mockApi()
    renderApp('/home')
    expect(await screen.findByRole('link', { name: 'Connect account' })).toHaveAttribute(
      'href',
      '/settings?tab=connections',
    )
  })
})
