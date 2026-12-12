import { screen, waitFor, within } from '@testing-library/react'
import { describe, expect, it } from 'vitest'
import { fixtures, mockApi, VIEWER_PERMISSIONS } from '../../test/mockApi.ts'
import { jsonResponse, renderApp } from '../../test/render.tsx'

describe('security settings', () => {
  it('lists sessions and signs out another device', async () => {
    const sessions = [
      {
        id: 'current-1',
        ip_address: '198.51.100.1',
        user_agent: 'Firefox on Windows',
        last_active_at: '2026-12-12T10:00:00Z',
        is_current: true,
      },
      {
        id: 'other-2',
        ip_address: '198.51.100.2',
        user_agent: 'Safari on iPhone',
        last_active_at: '2026-12-11T10:00:00Z',
        is_current: false,
      },
    ]
    const api = mockApi({
      'GET /me/sessions': { body: { data: sessions } },
      'DELETE /me/sessions/:id': { status: 204 },
    })
    const { user } = renderApp('/settings?tab=security')

    const other = (await screen.findByText('Safari on iPhone')).closest('li') as HTMLElement
    expect(within(other).queryByText('This device')).not.toBeInTheDocument()
    await user.click(within(other).getByRole('button', { name: 'Sign out' }))
    await waitFor(() =>
      expect(api.calls.some((c) => c.route === 'DELETE /me/sessions/other-2')).toBe(true),
    )
    expect(screen.getByText('This device')).toBeInTheDocument()
  })

  it('asks for the password before starting two-factor enrolment', async () => {
    let confirmed = false
    const api = mockApi({
      'GET /me/sessions': { body: { data: [] } },
      'GET /auth/user/confirmed-password-status': () => jsonResponse(200, { confirmed }),
      'POST /auth/user/confirm-password': () => {
        confirmed = true
        return new Response(null, { status: 201 })
      },
      'POST /auth/user/two-factor-authentication': { body: {} },
      'GET /auth/user/two-factor-qr-code': {
        body: { svg: '<svg xmlns="http://www.w3.org/2000/svg"/>', url: 'otpauth://x' },
      },
      'GET /auth/user/two-factor-secret-key': { body: { secretKey: 'ABCDEF123456' } },
    })
    const { user } = renderApp('/settings?tab=security')

    await user.click(await screen.findByRole('button', { name: 'Turn on two-factor' }))
    const dialog = await screen.findByRole('dialog', { name: 'Confirm your password' })
    await user.type(within(dialog).getByLabelText('Password'), 'correct horse battery')
    await user.click(within(dialog).getByRole('button', { name: 'Confirm' }))

    expect(await screen.findByText('ABCDEF123456')).toBeInTheDocument()
    expect(screen.getByRole('img', { name: 'QR code for your authenticator app' })).toHaveAttribute(
      'src',
      expect.stringMatching(/^data:image\/svg\+xml;base64,/),
    )
    expect(api.calls.map((c) => c.route)).toContain('POST /auth/user/two-factor-authentication')
  })
})

describe('workspace settings', () => {
  it('is read-only without workspace.manage', async () => {
    const viewer = fixtures.workspace({ roles: ['viewer'], permissions: VIEWER_PERMISSIONS })
    mockApi({ 'GET /workspaces': { body: { data: [viewer] } } })
    renderApp('/settings?tab=workspace')

    expect(
      await screen.findByText('Only owners and admins can change these settings.'),
    ).toBeInTheDocument()
    expect(screen.getByLabelText('Workspace name')).toBeDisabled()
    expect(screen.queryByRole('tab', { name: 'Audit log' })).not.toBeInTheDocument()
  })
})

describe('accepting an invitation', () => {
  const preview = {
    workspace_name: 'Acme Studio',
    inviter_name: 'Nadia',
    email: 'test.person@example.com',
    role_key: 'editor',
    expires_at: '2026-12-20T00:00:00Z',
  }

  it('shows the invitation to a signed-out visitor with ways to continue', async () => {
    mockApi({ 'POST /invitations/lookup': { body: { data: preview } } }, { signedIn: false })
    window.history.replaceState(null, '', '/invitations/accept#token=invite-token-123456789')
    renderApp('/invitations/accept')

    expect(await screen.findByText('Join Acme Studio')).toBeInTheDocument()
    expect(screen.getByRole('link', { name: 'Sign in to accept' })).toHaveAttribute(
      'href',
      '/sign-in?next=%2Finvitations%2Faccept',
    )
    expect(window.localStorage.getItem('autocanvas.pendingInvitation')).toBe(
      'invite-token-123456789',
    )
    expect(window.location.hash).toBe('')
  })

  it('lets the invited, signed-in user join', async () => {
    const joined = fixtures.workspace({
      id: 'w-joined',
      name: 'Acme Studio',
      type: 'organization',
      roles: ['editor'],
    })
    window.localStorage.setItem('autocanvas.pendingInvitation', 'invite-token-123456789')
    const api = mockApi({
      'POST /invitations/lookup': { body: { data: preview } },
      'POST /invitations/accept': { body: { data: joined } },
      'GET /workspaces': { body: { data: [fixtures.workspace(), joined] } },
    })
    const { user, router } = renderApp('/invitations/accept')

    await user.click(await screen.findByRole('button', { name: 'Join Acme Studio' }))
    await waitFor(() => expect(router.state.location.pathname).toBe('/home'))
    expect(api.calls.find((c) => c.route === 'POST /invitations/accept')?.body).toEqual({
      token: 'invite-token-123456789',
    })
    expect(window.localStorage.getItem('autocanvas.workspace')).toBe('w-joined')
    expect(window.localStorage.getItem('autocanvas.pendingInvitation')).toBeNull()
  })

  it('explains when signed in with a different email', async () => {
    mockApi({
      'POST /invitations/lookup': {
        body: { data: { ...preview, email: 'someone.else@example.com' } },
      },
    })
    window.localStorage.setItem('autocanvas.pendingInvitation', 'invite-token-123456789')
    renderApp('/invitations/accept')
    expect(await screen.findByRole('alert')).toHaveTextContent(
      'This invitation is for someone.else@example.com',
    )
    expect(screen.queryByRole('button', { name: /Join/ })).not.toBeInTheDocument()
  })
})
