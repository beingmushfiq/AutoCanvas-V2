import { screen, within } from '@testing-library/react'
import { describe, expect, it, vi } from 'vitest'
import { SystemStatusCard } from '../../features/home/SystemStatusCard.tsx'
import { jsonResponse, renderWithProviders } from '../../test/render.tsx'

function row(label: string) {
  const term = screen.getByText(label, { selector: 'dt' })
  return within(term.parentElement as HTMLElement)
}

describe('system status card', () => {
  it('calls the readiness endpoint and shows each dependency', async () => {
    const fetch = vi.fn<(request: Request) => Promise<Response>>(async () =>
      jsonResponse(200, { status: 'ok', checks: { database: 'ok', cache: 'ok' } }),
    )
    vi.stubGlobal('fetch', fetch)
    renderWithProviders(<SystemStatusCard />)
    expect(await screen.findByText('Database')).toBeInTheDocument()
    expect(row('API').getByText('Available')).toBeInTheDocument()
    expect(row('Database').getByText('Available')).toBeInTheDocument()
    const request = fetch.mock.calls[0]?.[0]
    expect(request && new URL(request.url).pathname).toBe('/api/v1/health/ready')
  })

  it('shows which dependency is down when readiness returns 503', async () => {
    vi.stubGlobal(
      'fetch',
      vi.fn(async () =>
        jsonResponse(503, {
          status: 'unavailable',
          checks: { database: 'unavailable', cache: 'ok' },
        }),
      ),
    )
    renderWithProviders(<SystemStatusCard />)
    expect(await screen.findByText('Database')).toBeInTheDocument()
    expect(row('Database').getByText('Unavailable')).toBeInTheDocument()
    expect(row('Cache').getByText('Available')).toBeInTheDocument()
  })

  it('reports an unreachable API without inventing dependency states', async () => {
    vi.stubGlobal(
      'fetch',
      vi.fn(async () => {
        throw new TypeError('Failed to fetch')
      }),
    )
    renderWithProviders(<SystemStatusCard />)
    expect(await screen.findByText(/could not be reached/)).toBeInTheDocument()
    expect(row('API').getByText('Unavailable')).toBeInTheDocument()
    expect(screen.queryByText('Database')).not.toBeInTheDocument()
  })
})
