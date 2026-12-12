import { screen } from '@testing-library/react'
import { beforeEach, describe, expect, it, vi } from 'vitest'
import { jsonResponse, renderApp } from '../../test/render.tsx'

beforeEach(() => {
  vi.stubGlobal(
    'fetch',
    vi.fn(async () => jsonResponse(200, { status: 'ok', checks: { database: 'ok', cache: 'ok' } })),
  )
})

describe('command palette', () => {
  it('opens with Ctrl+K and navigates to a module', async () => {
    const { user, router } = renderApp('/home')
    await screen.findByRole('heading', { level: 1 })
    await user.keyboard('{Control>}k{/Control}')
    const input = await screen.findByPlaceholderText('Type a module name or command…')
    await user.type(input, 'calendar')
    await user.keyboard('{Enter}')
    expect(router.state.location.pathname).toBe('/calendar')
    expect(await screen.findByRole('heading', { level: 1, name: 'Calendar' })).toBeInTheDocument()
  })

  it('opens from the search button and can switch theme', async () => {
    const { user } = renderApp('/home')
    await user.click(await screen.findByRole('button', { name: /Search or jump to/ }))
    await user.type(
      await screen.findByPlaceholderText('Type a module name or command…'),
      'theme: dark',
    )
    await user.keyboard('{Enter}')
    expect(document.documentElement.dataset.theme).toBe('dark')
  })

  it('says when nothing matches', async () => {
    const { user } = renderApp('/home')
    await user.keyboard('{Control>}k{/Control}')
    await user.type(
      await screen.findByPlaceholderText('Type a module name or command…'),
      'zzzz-nothing',
    )
    expect(screen.getByText('No matching modules or commands.')).toBeInTheDocument()
  })
})
