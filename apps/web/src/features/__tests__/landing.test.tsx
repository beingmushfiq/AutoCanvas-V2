import { screen, within } from '@testing-library/react'
import { describe, expect, it } from 'vitest'
import { mockApi } from '../../test/mockApi.ts'
import { renderApp } from '../../test/render.tsx'

describe('landing page', () => {
  it('shows a real product screenshot, labelled as a sample workspace', async () => {
    mockApi({}, { signedIn: false })
    renderApp('/')
    const hero = await screen.findByRole('img', {
      name: 'The AutoCanvas content calendar for the fictional brand Dhaka Roasters',
    })
    expect(hero).toHaveAttribute('src', '/landing/calendar.jpg')
    expect(screen.getAllByText('Sample workspace').length).toBeGreaterThan(0)
  })

  it('swaps to the screen for each step of how it works', async () => {
    mockApi({}, { signedIn: false })
    const { user } = renderApp('/')
    const steps = await screen.findByRole('tablist', { name: /From idea to published/ })
    expect(within(steps).getByRole('tab', { name: /Plan/ })).toHaveAttribute(
      'aria-selected',
      'true',
    )

    await user.click(within(steps).getByRole('tab', { name: /Reply/ }))
    expect(within(steps).getByRole('tab', { name: /Reply/ })).toHaveAttribute(
      'aria-selected',
      'true',
    )
    const panel = screen.getByRole('tabpanel')
    expect(within(panel).getByRole('img')).toHaveAttribute('src', '/landing/inbox.jpg')
  })
})
