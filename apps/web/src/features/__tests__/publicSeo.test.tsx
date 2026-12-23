import { screen } from '@testing-library/react'
import { describe, expect, it } from 'vitest'
import { expectNoA11yViolations } from '../../test/axe.ts'
import { mockApi } from '../../test/mockApi.ts'
import { renderApp } from '../../test/render.tsx'

describe('public SEO, AEO & GEO pages', () => {
  it('renders the public landing page at / for signed-out visitors with full meta & JSON-LD', async () => {
    mockApi({}, { signedIn: false })
    const { container } = renderApp('/')

    expect(
      await screen.findByRole('heading', {
        level: 1,
        name: /Social, ads and AI\s—\sfinally in one place\./i,
      }),
    ).toBeInTheDocument()
    expect(document.head.querySelector('meta[name="robots"]')).toHaveAttribute(
      'content',
      'index, follow',
    )
    expect(document.head.querySelector('link[rel="canonical"]')).toHaveAttribute(
      'href',
      expect.stringContaining('https://'),
    )
    expect(document.head.querySelector('meta[property="og:image"]')).toHaveAttribute(
      'content',
      expect.stringContaining('/brand/og-image.png'),
    )
    const ld = document.head.querySelector('script[data-ac-ld="route"]')
    expect(ld).not.toBeNull()
    const parsed = JSON.parse(ld?.textContent ?? '{}') as { '@graph'?: unknown[] }
    expect(Array.isArray(parsed['@graph'])).toBe(true)
    await expectNoA11yViolations(container)
  })

  it('renders /faq with visible Q&A matching FAQPage JSON-LD', async () => {
    mockApi({}, { signedIn: false })
    const { container } = renderApp('/faq')

    expect(
      await screen.findByRole('heading', { level: 1, name: /Frequently asked questions/i }),
    ).toBeInTheDocument()
    expect(screen.getByText('Does AutoCanvas hold or pool my advertising budget?')).toBeVisible()
    const ld = document.head.querySelector('script[data-ac-ld="route"]')
    const parsed = JSON.parse(ld?.textContent ?? '{}') as {
      '@type'?: string
      mainEntity?: unknown[]
    }
    expect(parsed['@type']).toBe('FAQPage')
    expect(parsed.mainEntity?.length).toBeGreaterThanOrEqual(5)
    await expectNoA11yViolations(container)
  })

  it('marks /privacy and /terms indexable with clean heading structure', async () => {
    mockApi({}, { signedIn: false })
    const privacy = renderApp('/privacy')
    expect(
      await screen.findByRole('heading', { level: 1, name: /Privacy & data handling/i }),
    ).toBeInTheDocument()
    expect(document.head.querySelector('meta[name="robots"]')).toHaveAttribute(
      'content',
      'index, follow',
    )
    privacy.unmount()

    renderApp('/terms')
    expect(
      await screen.findByRole('heading', { level: 1, name: /Terms summary/i }),
    ).toBeInTheDocument()
  })

  it('marks authenticated workspace routes as noindex, nofollow', async () => {
    mockApi({}, { signedIn: true })
    renderApp('/home')
    expect(await screen.findByRole('heading', { name: /Welcome,/i })).toBeInTheDocument()
    expect(document.head.querySelector('meta[name="robots"]')).toHaveAttribute(
      'content',
      'noindex, nofollow',
    )
  })
})
