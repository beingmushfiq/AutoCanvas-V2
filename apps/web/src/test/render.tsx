import { render } from '@testing-library/react'
import userEvent from '@testing-library/user-event'
import type { ReactElement } from 'react'
import { createMemoryRouter } from 'react-router'
import { RouterProvider } from 'react-router/dom'
import { AppProviders } from '../app/AppProviders.tsx'
import { routes } from '../app/routes.tsx'
import { createQueryClient } from '../lib/queryClient.ts'

function testQueryClient() {
  const client = createQueryClient()
  client.setDefaultOptions({ queries: { retry: false, staleTime: 0 } })
  return client
}

/** Renders the full app (shell + routes) at a path. */
export function renderApp(path = '/home') {
  const router = createMemoryRouter(routes, { initialEntries: [path] })
  const user = userEvent.setup()
  const result = render(
    <AppProviders queryClient={testQueryClient()}>
      <RouterProvider router={router} />
    </AppProviders>,
  )
  return { ...result, router, user }
}

/** Renders a component with app providers but no router. */
export function renderWithProviders(ui: ReactElement) {
  const user = userEvent.setup()
  return { ...render(<AppProviders queryClient={testQueryClient()}>{ui}</AppProviders>), user }
}

/** Stubs fetch for GET /api/v1/health/ready. */
export function jsonResponse(status: number, body: unknown) {
  return new Response(JSON.stringify(body), {
    status,
    headers: { 'Content-Type': 'application/json' },
  })
}
