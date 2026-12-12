import { screen, waitFor, within } from '@testing-library/react'
import { beforeEach, describe, expect, it, vi } from 'vitest'
import { expectNoA11yViolations } from '../../test/axe.ts'
import { jsonResponse, renderApp } from '../../test/render.tsx'
import { setMedia } from '../../test/setup.ts'
import { allModules } from '../navigation.ts'

beforeEach(() => {
  vi.stubGlobal(
    'fetch',
    vi.fn(async () => jsonResponse(200, { status: 'ok', checks: { database: 'ok', cache: 'ok' } })),
  )
})

describe('app shell', () => {
  it('lands on the Social Hub feed by default (D-011) and is honest that it is not built', async () => {
    const { router } = renderApp('/')
    expect(await screen.findByRole('heading', { level: 1, name: 'Social Hub' })).toBeInTheDocument()
    expect(router.state.location.pathname).toBe('/social-hub')
    expect(screen.getByText(/Social Hub is not built yet/)).toBeInTheDocument()
    expect(screen.getByText(/Planned for Stage 6/)).toBeInTheDocument()
  })

  it('lists all 18 modules in grouped navigation', async () => {
    renderApp('/home')
    const nav = await screen.findByRole('navigation', { name: 'Main navigation' })
    expect(within(nav).getAllByRole('link')).toHaveLength(18)
    expect(allModules).toHaveLength(18)
    expect(within(nav).getByRole('link', { name: 'Home' })).toHaveAttribute('aria-current', 'page')
  })

  it('collapses a navigation group', async () => {
    const { user } = renderApp('/home')
    const nav = await screen.findByRole('navigation', { name: 'Main navigation' })
    const group = within(nav).getByRole('button', { name: 'Administration' })
    expect(group).toHaveAttribute('aria-expanded', 'true')
    await user.click(group)
    expect(group).toHaveAttribute('aria-expanded', 'false')
    expect(within(nav).queryByRole('link', { name: 'Team' })).not.toBeInTheDocument()
  })

  it('shows an icon rail with accessible names on medium screens', async () => {
    setMedia({ width: 900 })
    renderApp('/home')
    const nav = await screen.findByRole('navigation', { name: 'Main navigation' })
    expect(within(nav).getByRole('link', { name: 'Calendar' })).toBeInTheDocument()
    expect(within(nav).queryByRole('button', { name: 'Administration' })).not.toBeInTheDocument()
  })

  it('remembers a collapsed sidebar', async () => {
    const { user, unmount } = renderApp('/home')
    await user.click(await screen.findByRole('button', { name: 'Collapse sidebar' }))
    expect(window.localStorage.getItem('autocanvas.sidebar')).toBe('collapsed')
    unmount()
    renderApp('/home')
    expect(await screen.findByRole('button', { name: 'Expand sidebar' })).toBeInTheDocument()
  })

  it('renders a not-found page for unknown routes', async () => {
    renderApp('/definitely/not/a/page')
    expect(await screen.findByRole('heading', { name: 'Page not found' })).toBeInTheDocument()
  })

  it('explains why sign-in-dependent controls are unavailable instead of faking them', async () => {
    const { user } = renderApp('/home')
    const create = await screen.findByRole('button', { name: 'Create' })
    expect(create).toHaveAttribute('aria-disabled', 'true')
    expect(create).toHaveAccessibleDescription('Available after sign-in is built (Stage 2).')
    await user.click(create) // no navigation or side effect
    expect(
      screen.getByRole('heading', { level: 1, name: 'Welcome to AutoCanvas' }),
    ).toBeInTheDocument()
  })

  it('has a skip link and a focusable main landmark', async () => {
    renderApp('/home')
    expect(await screen.findByRole('link', { name: 'Skip to main content' })).toHaveAttribute(
      'href',
      '#main',
    )
    expect(screen.getByRole('main')).toHaveAttribute('id', 'main')
  })

  it('shows an offline banner when the connection drops', async () => {
    renderApp('/home')
    await screen.findByRole('heading', { level: 1 })
    const onLine = vi.spyOn(navigator, 'onLine', 'get').mockReturnValue(false)
    window.dispatchEvent(new Event('offline'))
    expect(await screen.findByText(/You're offline/)).toBeInTheDocument()

    // Go back online: TanStack Query's onlineManager is global and would pause later tests.
    onLine.mockRestore()
    window.dispatchEvent(new Event('online'))
    await waitFor(() => expect(screen.queryByText(/You're offline/)).not.toBeInTheDocument())
  })

  it('has no detectable accessibility violations on Home', async () => {
    renderApp('/home')
    await screen.findByText('Database') // wait for the status card to settle
    await expectNoA11yViolations(document.body, { scope: 'page' })
  }, 30_000) // a full-page axe scan is slow under jsdom
})
