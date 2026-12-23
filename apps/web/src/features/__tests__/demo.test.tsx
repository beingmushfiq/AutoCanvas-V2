import { screen, waitFor, within } from '@testing-library/react'
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import { fixtures, mockApi } from '../../test/mockApi.ts'
import { renderApp } from '../../test/render.tsx'

const DEMO_ID = '01900000-0000-7000-8000-0000000000d1'
const expiresAt = new Date(Date.now() + 23.5 * 3_600_000).toISOString()

const progress = (done: string[] = []) => ({
  body: {
    data: {
      expires_at: expiresAt,
      tasks: ['draft_ai', 'schedule', 'approve', 'reply'].map((key) => ({
        key,
        done: done.includes(key),
      })),
    },
  },
})

describe('live demo', () => {
  const assign = vi.fn<(url: string) => void>()

  beforeEach(() => {
    vi.stubGlobal('location', { ...window.location, assign })
  })
  afterEach(() => {
    assign.mockReset()
    vi.restoreAllMocks()
  })

  it('opens a sandbox in one click from the landing page', async () => {
    const api = mockApi(
      {
        'GET /demo/challenge': {
          body: { data: { mode: 'pow', challenge: 'abc.123.sig', difficulty: 0 } },
        },
        'POST /demo/sandboxes': {
          status: 201,
          body: { data: { workspace_id: DEMO_ID, expires_at: expiresAt } },
        },
      },
      { signedIn: false },
    )
    const { user } = renderApp('/')

    await user.click((await screen.findAllByRole('button', { name: 'Try the live demo' }))[0]!)
    expect(
      await screen.findByRole('dialog', { name: 'Opening your demo workspace' }),
    ).toBeInTheDocument()

    await waitFor(() => expect(assign).toHaveBeenCalledWith('/home?demo=welcome'))
    expect(api.calls.find((c) => c.route === 'POST /demo/sandboxes')?.body).toEqual({
      locale: 'en',
      challenge: 'abc.123.sig',
      solution: '0',
    })
    expect(window.localStorage.getItem('autocanvas.workspace')).toBe(DEMO_ID)
  })

  it('explains the daily limit and offers an account instead', async () => {
    mockApi(
      {
        'GET /demo/challenge': {
          body: { data: { mode: 'pow', challenge: 'abc.123.sig', difficulty: 0 } },
        },
        'POST /demo/sandboxes': {
          status: 429,
          body: { error: { code: 'demo.limit_reached', message: 'Limit', request_id: 'r' } },
        },
      },
      { signedIn: false },
    )
    const { user } = renderApp('/')

    await user.click((await screen.findAllByRole('button', { name: 'Try the live demo' }))[0]!)
    const dialog = await screen.findByRole('dialog', {
      name: "You've tried the demo a few times today",
    })
    expect(within(dialog).getByRole('link', { name: 'Create free account' })).toHaveAttribute(
      'href',
      '/sign-up',
    )
  })

  it('shows the demo bar, the checklist from real progress, and a skippable tour', async () => {
    // jsdom lays nothing out; give elements a box so the tour has something to point at.
    vi.spyOn(Element.prototype, 'getBoundingClientRect').mockReturnValue({
      top: 40,
      left: 40,
      bottom: 80,
      right: 240,
      width: 200,
      height: 40,
      x: 40,
      y: 40,
      toJSON: () => ({}),
    } as DOMRect)
    window.localStorage.setItem('autocanvas.workspace', DEMO_ID)
    mockApi({
      'GET /workspaces': {
        body: { data: [fixtures.workspace({ id: DEMO_ID, demo: { expires_at: expiresAt } })] },
      },
      'GET /workspaces/:id/demo/progress': progress(['reply']),
    })
    const { user } = renderApp('/home?demo=welcome')

    expect(
      await screen.findByText(/Demo workspace with sample data · deleted in 24 hours/),
    ).toBeInTheDocument()
    const checklist = await screen.findByRole('region', { name: 'Try these' })
    await waitFor(() => expect(checklist).toHaveTextContent('1/4'))
    expect(
      within(checklist).getByRole('link', { name: /Reply to a customer.*done/ }),
    ).toBeInTheDocument()
    expect(
      within(checklist).getByRole('link', { name: /Draft a post with AI.*to do/ }),
    ).toHaveAttribute('href', '/ai-studio')

    const tour = await screen.findByRole('dialog', { name: 'Your demo checklist' })
    await user.click(within(tour).getByRole('button', { name: 'Skip tour' }))
    expect(screen.queryByRole('dialog', { name: 'Your demo checklist' })).not.toBeInTheDocument()
  })

  it('shows none of it in a real workspace', async () => {
    mockApi()
    renderApp('/home')
    await screen.findByRole('heading', { level: 1 })
    expect(screen.queryByText(/Demo workspace/)).not.toBeInTheDocument()
    expect(screen.queryByRole('region', { name: 'Try these' })).not.toBeInTheDocument()
  })
})
