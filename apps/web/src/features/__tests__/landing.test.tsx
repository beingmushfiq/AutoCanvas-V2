import { screen, within } from '@testing-library/react'
import { describe, expect, it } from 'vitest'
import { mockApi } from '../../test/mockApi.ts'
import { renderApp } from '../../test/render.tsx'

describe('landing page', () => {
  it('plays the product story, and lets a visitor jump to a step or pause it', async () => {
    mockApi({}, { signedIn: false })
    const { user } = renderApp('/')
    expect(
      await screen.findByRole('img', { name: /taking a post from idea to published/ }),
    ).toBeInTheDocument()

    const idea = screen.getByRole('button', { name: 'Idea' })
    expect(idea).toHaveAttribute('aria-current', 'step')
    await user.click(screen.getByRole('button', { name: 'Reply' }))
    expect(screen.getByRole('button', { name: 'Reply' })).toHaveAttribute('aria-current', 'step')
    expect(idea).not.toHaveAttribute('aria-current')

    await user.click(screen.getByRole('button', { name: 'Pause the animation' }))
    expect(screen.getByRole('button', { name: 'Play the animation' })).toBeInTheDocument()
  })

  it('tells how it works on real screenshots, labelled as a sample workspace', async () => {
    mockApi({}, { signedIn: false })
    renderApp('/')
    const story = await screen.findByRole('region', { name: /From idea to published/ })
    for (const step of ['Plan', 'Create and approve', 'Publish', 'Reply']) {
      expect(within(story).getByText(step)).toBeInTheDocument()
    }
    // The first step's real screen, annotated, before any scrolling.
    expect(within(story).getByRole('img', { name: /content calendar/ })).toHaveAttribute(
      'src',
      '/landing/calendar.jpg',
    )
    expect(within(story).getByText('Sample workspace')).toBeInTheDocument()
    expect(within(story).getByText('4 posts planned this week')).toBeInTheDocument()
  })

  it('switches between the screen recordings', async () => {
    mockApi({}, { signedIn: false })
    const { user } = renderApp('/')
    const tabs = await screen.findByRole('tablist', { name: 'See it move' })
    expect(within(tabs).getByRole('tab', { name: 'Calendar' })).toHaveAttribute(
      'aria-selected',
      'true',
    )
    await user.click(within(tabs).getByRole('tab', { name: 'Inbox' }))
    expect(within(tabs).getByRole('tab', { name: 'Inbox' })).toHaveAttribute(
      'aria-selected',
      'true',
    )
    const video = screen.getByLabelText('Screen recording: Answering a customer')
    expect(video).toHaveAttribute('poster', '/landing/clip-inbox.jpg')
  })

  it('opens an FAQ answer from its question', async () => {
    mockApi({}, { signedIn: false })
    const { user } = renderApp('/')
    const faq = await screen.findByRole('region', { name: 'Frequently asked questions' })
    const question = within(faq).getAllByRole('button')[0]!
    expect(question).toHaveAttribute('aria-expanded', 'false')
    await user.click(question)
    expect(question).toHaveAttribute('aria-expanded', 'true')
    expect(document.getElementById(question.getAttribute('aria-controls')!)).toBeInTheDocument()
  })
})
