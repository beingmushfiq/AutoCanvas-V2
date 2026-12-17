import { screen, waitFor, within } from '@testing-library/react'
import { describe, expect, it } from 'vitest'
import type { components } from '@autocanvas/api-client'
import { expectNoA11yViolations } from '../../test/axe.ts'
import { fixtures, mockApi } from '../../test/mockApi.ts'
import { jsonResponse, renderApp } from '../../test/render.tsx'

type Detail = components['schemas']['WebsiteProjectDetail']
type PageDetail = components['schemas']['WebsitePageDetail']

const SITE = '01900000-0000-7000-8000-0000000000a1'
const PAGE = '01900000-0000-7000-8000-0000000000b1'
const REV = '01900000-0000-7000-8000-0000000000c1'

const theme = {
  primary: '#0F6E5C',
  accent: '#C2410C',
  background: '#FFFFFF',
  text: '#1F2933',
  font_heading: 'sans',
  font_body: 'sans',
  radius: 'small',
  width: 'normal',
} as const

function page(overrides: Partial<PageDetail> = {}): PageDetail {
  return {
    id: PAGE,
    path: '/',
    title: 'Home',
    position: 1,
    in_nav: true,
    status: 'draft',
    review_note: null,
    reviewed_by: null,
    reviewed_at: null,
    current_revision_id: REV,
    approved_revision_id: null,
    unapproved_changes: true,
    live: false,
    revision: {
      id: REV,
      number: 1,
      title: 'Home',
      note: null,
      created_by: 'Ada',
      created_at: '2026-12-18T09:00:00Z',
      sections: [
        {
          type: 'hero',
          heading: 'Coffee roasted this week',
          subheading: '',
          cta_label: '',
          cta_href: '',
          image_id: null,
        },
      ],
      seo: { title: '', description: '' },
    },
    revisions: [
      {
        id: REV,
        number: 1,
        title: 'Home',
        note: null,
        created_by: 'Ada',
        created_at: '2026-12-18T09:00:00Z',
      },
    ],
    ...overrides,
  }
}

function site(overrides: Partial<Detail> = {}): Detail {
  const p = page()
  return {
    id: SITE,
    name: 'Northwind Coffee',
    slug: 'northwind-coffee-abc123',
    site_type: 'business',
    locale: 'en',
    client_name: null,
    brand_id: null,
    brief: {},
    theme,
    hosting: {
      provider: 'simulated',
      site_id: 'simulated-x',
      staging_url: 'http://localhost:8000/api/v1/hosted/northwind-coffee-abc123',
      simulated: true,
    },
    live_release: null,
    live_url: null,
    health: { status: null, error: null, checked_at: null },
    maintenance_plan: 'none',
    next_review_on: null,
    counts: { pages: 1, in_review: 0, new_submissions: 0 },
    created_at: '2026-12-18T09:00:00Z',
    pages: [{ ...p }],
    forms: [],
    redirects: [],
    domains: [],
    milestones: [],
    ...overrides,
  }
}

function base(s: Detail = site(), pg: PageDetail = page()) {
  return {
    'GET /workspaces/:id/websites': { body: { data: [s] } },
    'GET /workspaces/:id/websites/:p': { body: { data: s } },
    'GET /workspaces/:id/websites/:p/pages/:pg': { body: { data: pg } },
    'GET /workspaces/:id/websites/:p/pages/:pg/preview': {
      body: {
        data: {
          html: '<!DOCTYPE html><html lang="en"><head><title>Home</title></head><body><main><h1>Coffee roasted this week</h1></main></body></html>',
        },
      },
    },
    'GET /workspaces/:id/websites/:p/inspection': {
      body: { data: { source: 'release', findings: [], sitemap: [] } },
    },
    'GET /workspaces/:id/websites/:p/releases': { body: { data: { releases: [], events: [] } } },
    'GET /workspaces/:id/media': {
      body: { data: [], meta: { next_cursor: null, prev_cursor: null, per_page: 50 } },
    },
  }
}

describe('websites', () => {
  it('explains when Website Studio is switched off', async () => {
    mockApi({ 'GET /workspaces': { body: { data: [fixtures.workspace({ features: [] })] } } })
    renderApp('/websites')
    expect(await screen.findByText("Website Studio isn't switched on here")).toBeInTheDocument()
  })

  it('creates a site and opens it', async () => {
    const api = mockApi({
      ...base(),
      'POST /workspaces/:id/websites': { status: 201, body: { data: site() } },
    })
    const { user } = renderApp('/websites')

    expect(await screen.findByRole('link', { name: 'Northwind Coffee' })).toBeInTheDocument()
    await user.click(screen.getByRole('button', { name: 'New site' }))
    const dialog = await screen.findByRole('dialog', { name: 'New site' })
    await user.type(within(dialog).getByLabelText('Site name'), 'Harbour Bakery')
    await user.selectOptions(within(dialog).getByLabelText('Kind of site'), 'landing')
    await user.click(within(dialog).getByRole('button', { name: 'Create site' }))
    await waitFor(() =>
      expect(
        api.calls.find((c) => c.route.startsWith('POST') && c.route.endsWith('/websites'))?.body,
      ).toEqual({
        name: 'Harbour Bakery',
        site_type: 'landing',
        brand_id: null,
        client_name: null,
      }),
    )
    expect(
      await screen.findByRole('heading', { name: 'Northwind Coffee', level: 1 }),
    ).toBeInTheDocument()
  })

  it('saves page sections as a new draft and sends it for review', async () => {
    const api = mockApi({
      ...base(),
      'PATCH /workspaces/:id/websites/:p/pages/:pg': { body: { data: page() } },
      'POST /workspaces/:id/websites/:p/pages/:pg/submit': {
        body: { data: page({ status: 'in_review' }) },
      },
    })
    const { user } = renderApp(`/websites/${SITE}`)

    const heading = await screen.findByLabelText('Heading')
    await user.clear(heading)
    await user.type(heading, 'Fresh every Monday')
    await user.selectOptions(screen.getByLabelText('Section type'), 'faq')
    await user.click(screen.getByRole('button', { name: 'Add section' }))
    await user.type(screen.getByLabelText('Question 1'), 'Do you deliver?')
    await user.type(screen.getByLabelText('Answer 1'), 'Yes, on weekdays.')
    await user.click(screen.getByRole('button', { name: 'Save draft' }))
    await waitFor(() => {
      const body = api.calls.find((c) => c.route.startsWith('PATCH'))?.body as {
        sections: { type: string; heading?: string; items?: unknown[] }[]
      }
      expect(body.sections[0]?.heading).toBe('Fresh every Monday')
      expect(body.sections[1]).toEqual({
        type: 'faq',
        heading: '',
        items: [{ question: 'Do you deliver?', answer: 'Yes, on weekdays.' }],
      })
    })

    await user.click(screen.getByRole('button', { name: 'Submit for review' }))
    await waitFor(() => expect(api.calls.some((c) => c.route.endsWith('/submit'))).toBe(true))
    // The preview is sandboxed: no scripts, no same-origin access.
    expect(screen.getByTitle('Preview of Home')).toHaveAttribute('sandbox', '')
  })

  it('asks for a note before requesting changes', async () => {
    const api = mockApi({
      ...base(),
      'POST /workspaces/:id/websites/:p/pages/:pg/review': {
        body: { data: page({ status: 'changes_requested' }) },
      },
    })
    const { user } = renderApp(`/websites/${SITE}`)

    await user.click(await screen.findByRole('button', { name: 'Request changes' }))
    const dialog = await screen.findByRole('dialog')
    expect(within(dialog).getByRole('button', { name: 'Send' })).toHaveAttribute(
      'aria-disabled',
      'true',
    )
    await user.type(within(dialog).getByLabelText('What needs changing'), 'Add opening hours')
    await user.click(within(dialog).getByRole('button', { name: 'Send' }))
    await waitFor(() =>
      expect(api.calls.find((c) => c.route.endsWith('/review'))?.body).toEqual({
        decision: 'request_changes',
        note: 'Add opening hours',
      }),
    )
  })

  it('shows what blocks a release and rolls back only with a reason', async () => {
    const release = {
      id: '01900000-0000-7000-8000-0000000000d1',
      number: 1,
      status: 'ready' as const,
      provider: 'simulated' as const,
      url: null,
      live: false,
      checksum_sha256: 'a'.repeat(64),
      size_bytes: 20480,
      file_count: 6,
      pages: [],
      findings: [],
      note: null,
      error: null,
      created_by: 'Ada',
      created_at: '2026-12-18T09:00:00Z',
      ready_at: '2026-12-18T09:00:01Z',
    }
    const api = mockApi({
      ...base(site({ live_release: { id: 'x', number: 2, ready_at: null } })),
      'GET /workspaces/:id/websites/:p/inspection': {
        body: {
          data: {
            source: 'release',
            findings: [
              {
                severity: 'error',
                code: 'image_alt_missing',
                message: '"photo.jpg" on "Home" has no alt text.',
                page_id: PAGE,
              },
            ],
            sitemap: [],
          },
        },
      },
      'GET /workspaces/:id/websites/:p/releases': {
        body: { data: { releases: [release], events: [] } },
      },
      'POST /workspaces/:id/websites/:p/releases/:r/rollback': () =>
        jsonResponse(200, { data: site() }),
    })
    const { user } = renderApp(`/websites/${SITE}?tab=publish`)

    expect(await screen.findByText('"photo.jpg" on "Home" has no alt text.')).toBeInTheDocument()
    expect(screen.getByRole('button', { name: 'Publish a new release' })).toHaveAttribute(
      'aria-disabled',
      'true',
    )

    await user.click(screen.getByRole('button', { name: 'Restore this release' }))
    const dialog = await screen.findByRole('dialog', { name: 'Restore release 1?' })
    await user.type(within(dialog).getByLabelText('Why are you rolling back?'), 'Wrong prices')
    await user.click(within(dialog).getByRole('button', { name: 'Restore release 1' }))
    await waitFor(() =>
      expect(api.calls.find((c) => c.route.endsWith('/rollback'))?.body).toEqual({
        reason: 'Wrong prices',
      }),
    )
  })

  it('shows the DNS record that proves domain ownership', async () => {
    mockApi(
      base(
        site({
          domains: [
            {
              id: 'd1',
              hostname: 'www.northwind.example',
              status: 'pending',
              is_primary: true,
              ssl_status: 'none',
              verified_at: null,
              token_expires_at: '2026-12-21T09:00:00Z',
              last_error: null,
              checked_at: null,
              records: [
                {
                  type: 'TXT',
                  name: '_autocanvas.www.northwind.example',
                  value: 'autocanvas-verify=abc',
                },
              ],
            },
          ],
        }),
      ),
    )
    renderApp(`/websites/${SITE}?tab=publish`)
    expect(await screen.findByText('_autocanvas.www.northwind.example')).toBeInTheDocument()
    expect(screen.getByText('autocanvas-verify=abc')).toBeInTheDocument()
  })

  it('has no detectable accessibility violations', async () => {
    mockApi(base())
    const { container } = renderApp(`/websites/${SITE}`)
    await screen.findByLabelText('Heading')
    await expectNoA11yViolations(container)
  })
})
