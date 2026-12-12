import { screen, waitFor } from '@testing-library/react'
import { describe, expect, it } from 'vitest'
import { safeNextPath } from '../../lib/safeNextPath.ts'
import { expectNoA11yViolations } from '../../test/axe.ts'
import { fixtures, mockApi, validationError } from '../../test/mockApi.ts'
import { jsonResponse, renderApp } from '../../test/render.tsx'

/** A session that becomes signed in after a successful sign-in call. */
function statefulSession(twoFactor = false) {
  let signedIn = false
  const unauth = jsonResponse(401, {
    error: { code: 'unauthenticated', message: 'Sign in to continue.', request_id: 'req_test' },
  })
  return mockApi({
    'GET /me': () => (signedIn ? jsonResponse(200, { data: fixtures.user() }) : unauth.clone()),
    'POST /auth/login': () => {
      if (!twoFactor) signedIn = true
      return jsonResponse(200, { two_factor: twoFactor })
    },
    'POST /auth/two-factor-challenge': (_req, body) => {
      if ((body as { code?: string }).code !== '123456')
        return jsonResponse(422, validationError({ code: ['Invalid code'] }).body)
      signedIn = true
      return new Response(null, { status: 204 })
    },
  })
}

describe('route guard', () => {
  it('sends signed-out visitors to sign-in and remembers where they were going', async () => {
    mockApi({}, { signedIn: false })
    const { router } = renderApp('/team')
    expect(await screen.findByRole('heading', { name: 'Sign in' })).toBeInTheDocument()
    expect(router.state.location.pathname).toBe('/sign-in')
    expect(router.state.location.search).toBe('?next=%2Fteam')
  })

  it('only allows relative same-app destinations after sign-in', () => {
    expect(safeNextPath('/team?x=1')).toBe('/team?x=1')
    expect(safeNextPath('https://evil.example')).toBe('/')
    expect(safeNextPath('//evil.example')).toBe('/')
    expect(safeNextPath('/\\evil.example')).toBe('/')
    expect(safeNextPath(null)).toBe('/')
  })
})

describe('sign in', () => {
  it('signs in and returns to the requested page', async () => {
    const api = statefulSession()
    const { user, router } = renderApp('/sign-in?next=%2Fteam')
    await user.type(await screen.findByLabelText('Email'), 'test.person@example.com')
    await user.type(screen.getByLabelText('Password'), 'correct horse battery')
    await user.click(screen.getByRole('button', { name: 'Sign in' }))

    await waitFor(() => expect(router.state.location.pathname).toBe('/team'))
    const login = api.calls.find((c) => c.route === 'POST /auth/login')
    expect(login?.body).toEqual({
      email: 'test.person@example.com',
      password: 'correct horse battery',
      remember: false,
    })
    // CSRF cookie is requested before the first state-changing call.
    expect(api.calls.findIndex((c) => c.route === 'GET /auth/csrf-cookie')).toBeLessThan(
      api.calls.indexOf(login!),
    )
  })

  it('asks for the second factor, then signs in', async () => {
    statefulSession(true)
    const { user, router } = renderApp('/sign-in')
    await user.type(await screen.findByLabelText('Email'), 'test.person@example.com')
    await user.type(screen.getByLabelText('Password'), 'correct horse battery')
    await user.click(screen.getByRole('button', { name: 'Sign in' }))

    const code = await screen.findByLabelText('Authentication code')
    expect(code).toHaveFocus()
    await user.type(code, '000000')
    await user.click(screen.getByRole('button', { name: 'Continue' }))
    expect(await screen.findByRole('alert')).toHaveTextContent("That code didn't work")

    await user.clear(code)
    await user.type(code, '123456')
    await user.click(screen.getByRole('button', { name: 'Continue' }))
    await waitFor(() => expect(router.state.location.pathname).toBe('/social-hub'))
  })

  it('does not reveal whether the email or the password was wrong', async () => {
    mockApi(
      {
        'POST /auth/login': validationError({
          email: ['These credentials do not match our records.'],
        }),
      },
      { signedIn: false },
    )
    const { user } = renderApp('/sign-in')
    await user.type(await screen.findByLabelText('Email'), 'who@example.com')
    await user.type(screen.getByLabelText('Password'), 'whatever')
    await user.click(screen.getByRole('button', { name: 'Sign in' }))
    expect(await screen.findByRole('alert')).toHaveTextContent(
      "That email and password don't match an account.",
    )
  })

  it('has no detectable accessibility violations', async () => {
    mockApi({}, { signedIn: false })
    renderApp('/sign-in')
    await screen.findByLabelText('Email')
    await expectNoA11yViolations(document.body, { scope: 'page' })
  }, 30_000)
})

describe('sign up and recovery', () => {
  it('registers and tells the user to check their email', async () => {
    const api = mockApi(
      {
        'POST /auth/register': { status: 202, body: { status: 'verification_sent', message: 'x' } },
      },
      { signedIn: false },
    )
    const { user } = renderApp('/sign-up')
    await user.type(await screen.findByLabelText('Full name'), 'Mina Rahman')
    await user.type(screen.getByLabelText('Email'), 'mina@example.com')
    await user.type(screen.getByLabelText('New password'), 'a long enough password')
    await user.type(screen.getByLabelText('Confirm password'), 'a long enough password')
    await user.click(screen.getByRole('button', { name: 'Create account' }))

    expect(await screen.findByText('We sent a link to mina@example.com')).toBeInTheDocument()
    const body = api.calls.find((c) => c.route === 'POST /auth/register')?.body as Record<
      string,
      string
    >
    expect(body).toMatchObject({ name: 'Mina Rahman', email: 'mina@example.com', locale: 'en' })
    expect(body.timezone).toBeTruthy()
  })

  it('checks password length and confirmation before submitting', async () => {
    const api = mockApi({}, { signedIn: false })
    const { user } = renderApp('/sign-up')
    await user.type(await screen.findByLabelText('Full name'), 'Mina')
    await user.type(screen.getByLabelText('Email'), 'mina@example.com')
    await user.type(screen.getByLabelText('New password'), 'short')
    await user.type(screen.getByLabelText('Confirm password'), 'different')
    await user.click(screen.getByRole('button', { name: 'Create account' }))

    expect(await screen.findByText('Use 12 to 128 characters.')).toBeInTheDocument()
    expect(api.calls.some((c) => c.route === 'POST /auth/register')).toBe(false)
  })

  it('verifies the email using the parameters in the link fragment and clears them', async () => {
    const api = mockApi(
      { 'POST /auth/email/verify/:id/:hash': { status: 204 } },
      { signedIn: false },
    )
    window.history.replaceState(
      null,
      '',
      '/verify-email#id=u1&hash=h1&expires=1999999999&signature=s1',
    )
    renderApp('/verify-email')
    expect(await screen.findByText('Email verified')).toBeInTheDocument()
    expect(api.calls.some((c) => c.route === 'POST /auth/email/verify/u1/h1')).toBe(true)
    expect(window.location.hash).toBe('')
  })

  it('resets the password with the token from the link', async () => {
    const api = mockApi(
      { 'POST /auth/reset-password': { body: { message: 'ok' } } },
      { signedIn: false },
    )
    window.history.replaceState(null, '', '/reset-password#token=t0k3n&email=mina%40example.com')
    const { user } = renderApp('/reset-password')
    await user.type(await screen.findByLabelText('New password'), 'a brand new passphrase')
    await user.type(screen.getByLabelText('Confirm password'), 'a brand new passphrase')
    await user.click(screen.getByRole('button', { name: 'Set new password' }))

    expect(await screen.findByText(/Your password has been changed/)).toBeInTheDocument()
    expect(api.calls.find((c) => c.route === 'POST /auth/reset-password')?.body).toEqual({
      token: 't0k3n',
      email: 'mina@example.com',
      password: 'a brand new passphrase',
      password_confirmation: 'a brand new passphrase',
    })
  })
})
