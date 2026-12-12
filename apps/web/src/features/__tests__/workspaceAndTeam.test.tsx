import { screen, waitFor, within } from '@testing-library/react'
import { describe, expect, it } from 'vitest'
import { expectNoA11yViolations } from '../../test/axe.ts'
import { fixtures, mockApi, VIEWER_PERMISSIONS } from '../../test/mockApi.ts'
import { renderApp } from '../../test/render.tsx'

const org = fixtures.workspace({
  id: '01900000-0000-7000-8000-0000000000a2',
  name: 'Acme Studio',
  type: 'organization',
  organization: { id: 'o1', name: 'Acme' },
})
const personal = fixtures.workspace()

const members = [
  {
    id: 'm1',
    user: {
      id: 'u1',
      name: 'Test Person',
      email: 'test.person@example.com',
      two_factor_enabled: true,
    },
    role_keys: ['owner'],
    status: 'active',
    joined_at: '2026-12-01T10:00:00Z',
    is_current_user: true,
  },
  {
    id: 'm2',
    user: { id: 'u2', name: 'Rahim Uddin', email: 'rahim@example.com', two_factor_enabled: false },
    role_keys: ['editor'],
    status: 'active',
    joined_at: '2026-12-02T10:00:00Z',
    is_current_user: false,
  },
]
const roles = ['owner', 'admin', 'editor', 'contributor', 'viewer'].map((key) => ({
  key,
  name: key[0]!.toUpperCase() + key.slice(1),
  description: `${key} description`,
  is_system: true,
  permissions: [],
}))

function teamApi(workspace = org, extra = {}) {
  return mockApi({
    'GET /workspaces': { body: { data: [personal, workspace] } },
    'GET /workspaces/:id/members': { body: { data: members } },
    'GET /workspaces/:id/invitations': { body: { data: [] } },
    'GET /workspaces/:id/roles': { body: { data: roles } },
    ...extra,
  })
}

describe('workspace switcher', () => {
  it('switches the active workspace and remembers it', async () => {
    teamApi()
    const { user } = renderApp('/home')
    await user.click(await screen.findByRole('button', { name: 'Workspace: Personal' }))
    await user.click(await screen.findByRole('menuitemradio', { name: /Acme Studio/ }))

    expect(
      await screen.findByRole('button', { name: 'Workspace: Acme Studio' }),
    ).toBeInTheDocument()
    expect(window.localStorage.getItem('autocanvas.workspace')).toBe(org.id)
  })
})

describe('team page', () => {
  it('lists members and lets an owner invite someone', async () => {
    window.localStorage.setItem('autocanvas.workspace', org.id)
    const api = teamApi(org, {
      'POST /workspaces/:id/invitations': {
        status: 201,
        body: {
          data: {
            id: 'i1',
            email: 'new@example.com',
            role_key: 'editor',
            invited_by: 'Test Person',
            expires_at: '2026-12-20T00:00:00Z',
            created_at: '2026-12-13T00:00:00Z',
          },
        },
      },
    })
    const { user } = renderApp('/team')

    const table = await screen.findByRole('table')
    expect(within(table).getByText('Rahim Uddin')).toBeInTheDocument()
    expect(within(table).getByText('No two-factor')).toBeInTheDocument()

    await user.click(screen.getByRole('button', { name: 'Invite people' }))
    const dialog = await screen.findByRole('dialog', { name: 'Invite someone' })
    await user.type(within(dialog).getByLabelText('Email'), 'new@example.com')
    await user.click(within(dialog).getByRole('button', { name: 'Send invitation' }))

    expect(await screen.findByText('Invitation sent to new@example.com.')).toBeInTheDocument()
    expect(
      api.calls.find((c) => c.route === `POST /workspaces/${org.id}/invitations`)?.body,
    ).toEqual({ email: 'new@example.com', role_key: 'editor' })
  })

  it("changes a member's role", async () => {
    window.localStorage.setItem('autocanvas.workspace', org.id)
    const api = teamApi(org, {
      'PATCH /workspaces/:id/members/:m': {
        body: { data: { ...members[1], role_keys: ['viewer'] } },
      },
    })
    const { user } = renderApp('/team')

    await user.click(await screen.findByRole('button', { name: 'Actions for Rahim Uddin' }))
    await user.click(await screen.findByRole('menuitem', { name: 'Change role' }))
    const dialog = await screen.findByRole('dialog', { name: 'Change role for Rahim Uddin' })
    await user.click(within(dialog).getByRole('combobox', { name: 'Role' }))
    await user.click(await screen.findByRole('option', { name: /^Viewer/ }))
    await user.click(within(dialog).getByRole('button', { name: 'Save changes' }))

    await waitFor(() =>
      expect(
        api.calls.find((c) => c.route === `PATCH /workspaces/${org.id}/members/m2`)?.body,
      ).toEqual({ role_keys: ['viewer'] }),
    )
  })

  it('shows viewers the team without management controls', async () => {
    const viewerOrg = {
      ...org,
      membership: { ...org.membership, role_keys: ['viewer'], permissions: VIEWER_PERMISSIONS },
    }
    window.localStorage.setItem('autocanvas.workspace', org.id)
    const api = teamApi(viewerOrg)
    renderApp('/team')

    expect(await screen.findByText('Rahim Uddin')).toBeInTheDocument()
    expect(screen.queryByRole('button', { name: 'Invite people' })).not.toBeInTheDocument()
    expect(screen.queryByRole('button', { name: /Actions for/ })).not.toBeInTheDocument()
    expect(screen.getByRole('button', { name: 'Leave' })).toBeInTheDocument()
    expect(api.calls.some((c) => c.route.endsWith('/invitations'))).toBe(false)
  })

  it('has no detectable accessibility violations', async () => {
    window.localStorage.setItem('autocanvas.workspace', org.id)
    teamApi()
    renderApp('/team')
    await screen.findByRole('table')
    await expectNoA11yViolations(document.body, { scope: 'page' })
  }, 30_000)
})

describe('account banners', () => {
  it('asks unverified users to verify and can resend the email', async () => {
    const api = mockApi({
      'GET /me': { body: { data: fixtures.user({ email_verified: false }) } },
      'POST /auth/email/verification-notification': {
        status: 202,
        body: { status: 'verification_sent', message: 'x' },
      },
    })
    const { user } = renderApp('/home')
    expect(
      await screen.findByText(/Verify your email \(test.person@example.com\)/),
    ).toBeInTheDocument()
    await user.click(screen.getByRole('button', { name: 'Resend email' }))
    expect(await screen.findByText('Sent. Check your inbox.')).toBeInTheDocument()
    expect(api.calls.some((c) => c.route === 'POST /auth/email/verification-notification')).toBe(
      true,
    )
  })

  it('explains when a workspace requires two-factor', async () => {
    const blocked = fixtures.workspace({
      name: 'Secure Co',
      type: 'organization',
      mfaSatisfied: false,
      roles: ['admin'],
    })
    mockApi({ 'GET /workspaces': { body: { data: [blocked] } } })
    renderApp('/home')
    expect(
      await screen.findByText(/Secure Co requires two-factor authentication/),
    ).toBeInTheDocument()
    expect(screen.getByRole('link', { name: 'Set up two-factor' })).toHaveAttribute(
      'href',
      '/settings?tab=security',
    )
  })
})
