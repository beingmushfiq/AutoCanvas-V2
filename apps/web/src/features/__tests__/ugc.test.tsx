import { screen, waitFor, within } from '@testing-library/react'
import { describe, expect, it } from 'vitest'
import type { components } from '@autocanvas/api-client'
import { expectNoA11yViolations } from '../../test/axe.ts'
import { fixtures, mockApi } from '../../test/mockApi.ts'
import { renderApp } from '../../test/render.tsx'

type Campaign = components['schemas']['UgcCampaign']
type Participant = components['schemas']['UgcParticipant']
type Deliverable = components['schemas']['UgcDeliverableData']

const catalog = {
  channels: [
    { key: 'instagram', label: 'Instagram' },
    { key: 'test_network', label: 'Test Network' },
  ],
  content_classes: [
    { key: 'authentic', label: 'Shot by the creator' },
    { key: 'synthetic', label: 'Synthetic (AI avatar or voice, with documented consent)' },
  ],
  release_kinds: [
    { key: 'talent', label: 'Talent release' },
    { key: 'likeness_voice', label: 'Likeness and voice consent' },
  ],
}

function campaign(overrides: Partial<Campaign> = {}): Campaign {
  return {
    id: '01900000-0000-7000-8000-0000000000e1',
    brand: { id: 'b1', name: 'Northwind Coffee' },
    name: 'Cold brew summer',
    status: 'open',
    objective: 'Show cold brew at home',
    audience: 'Coffee lovers',
    product: 'Cold brew',
    key_messages: ['Ready in seconds'],
    platforms: ['instagram'],
    deliverables: [{ kind: 'video', quantity: 2, duration_seconds: 30, aspect_ratio: '9:16' }],
    creator_brief: 'Hook: the 7am rush.',
    deadline: '2027-01-31',
    rights: {
      channels: ['instagram'],
      territories: ['worldwide'],
      term_days: 365,
      paid_usage: false,
      edits_allowed: true,
    },
    currency: 'USD',
    opened_at: '2026-12-16T09:00:00Z',
    created_at: '2026-12-16T09:00:00Z',
    budget: 150000,
    missing: [],
    counts: { creators: 1, awaiting_review: 1, approved: 0 },
    ...overrides,
  }
}

const participant = (overrides: Partial<Participant> = {}): Participant => ({
  id: 'p1',
  status: 'accepted',
  fee: 50000,
  responded_at: null,
  creator: {
    id: 'c1',
    name: 'Maya Lens',
    handle: '@mayalens',
    email: 'maya@example.com',
    joined: true,
  },
  licences: [],
  releases: [],
  milestones: [],
  ...overrides,
})

const deliverable = (overrides: Partial<Deliverable> = {}): Deliverable => ({
  id: '01900000-0000-7000-8000-0000000000f1',
  campaign_id: campaign().id,
  creator: { id: 'c1', name: 'Maya Lens' },
  title: 'Morning pour',
  status: 'submitted',
  content_class: 'authentic',
  disclosure: '#ad',
  is_testimonial: false,
  substantiation: null,
  in_library: false,
  current_revision: {
    id: 'r1',
    number: 1,
    note: null,
    submitted_at: '2026-12-16T10:00:00Z',
    file: {
      id: 'f1',
      filename: 'pour.jpg',
      status: 'ready',
      mime_type: 'image/jpeg',
      size_bytes: 1000,
      failure_reason: null,
      url: 'https://storage.test/pour.jpg',
      thumbnail_url: null,
    },
  },
  created_at: '2026-12-16T10:00:00Z',
  updated_at: '2026-12-16T10:00:00Z',
  revisions: [],
  comments: [],
  approval_problems: [],
  ...overrides,
})

const base = { 'GET /workspaces/:id/ugc/catalog': { body: { data: catalog } } }

describe('ugc studio', () => {
  it('shows invited creators only UGC Studio and their settings', async () => {
    const creatorOnly = fixtures.workspace({ roles: ['creator'], permissions: ['ugc.submit'] })
    mockApi({
      ...base,
      'GET /workspaces': { body: { data: [creatorOnly] } },
      'GET /workspaces/:id/ugc/my/campaigns': {
        body: {
          data: [
            {
              campaign: campaign({ budget: undefined }),
              participation: participant({ status: 'invited' }),
            },
          ],
        },
      },
    })
    const { router } = renderApp('/')

    await waitFor(() => expect(router.state.location.pathname).toBe('/ugc-studio'))
    // The shell is lazy-loaded, so its navigation renders just after the redirect.
    const nav = await screen.findByRole('navigation', { name: /main/i })
    const links = (region: HTMLElement) =>
      within(region)
        .getAllByRole('link')
        .map((a) => a.textContent)
    expect(links(nav)).toEqual(['UGC Studio'])
    // Settings sits in the workspace group pinned below the main navigation.
    expect(links(screen.getByRole('navigation', { name: 'Workspace navigation' }))).toEqual([
      'Settings',
    ])
    const card = await screen.findByRole('link', { name: /Cold brew summer/ })
    expect(card).toHaveTextContent('Invited')
    expect(card).toHaveTextContent('$500.00')
  })

  it('explains when the service is switched off', async () => {
    mockApi({ 'GET /workspaces': { body: { data: [fixtures.workspace({ features: [] })] } } })
    renderApp('/ugc-studio')
    expect(await screen.findByText("UGC isn't switched on here")).toBeInTheDocument()
    expect(screen.queryByRole('link', { name: 'UGC Studio' })).not.toBeInTheDocument()
  })

  it('creates a campaign from a full brief', async () => {
    const api = mockApi({
      ...base,
      'GET /workspaces/:id/brands': {
        body: { data: [fixtures.brand({ id: 'b1', name: 'Northwind Coffee' })] },
      },
      'POST /workspaces/:id/ugc/campaigns': {
        status: 201,
        body: { data: campaign({ status: 'draft' }) },
      },
      'GET /workspaces/:id/ugc/campaigns/:c': {
        body: { data: { ...campaign({ status: 'draft' }), participants: [] } },
      },
      'GET /workspaces/:id/ai/providers': { body: { data: [] } },
      'GET /workspaces/:id/ai/generations': { body: { data: [] } },
    })
    const { user, router } = renderApp('/ugc-studio/campaigns/new')

    await user.type(await screen.findByLabelText('Campaign name'), 'Cold brew summer')
    await user.type(screen.getByLabelText('Objective'), 'Show cold brew at home')
    await user.type(screen.getByLabelText('Budget'), '1500')
    await user.click(screen.getByRole('checkbox', { name: 'Instagram' }))
    await user.click(screen.getByRole('button', { name: 'Create campaign' }))

    await waitFor(() =>
      expect(router.state.location.pathname).toBe(`/ugc-studio/campaigns/${campaign().id}`),
    )
    const body = api.calls.find((c) => c.route.endsWith('/ugc/campaigns'))?.body as {
      name: string
      brand_id: string
      budget: number
      rights: { channels: string[]; territories: string[] }
      deliverables: unknown[]
    }
    expect(body).toMatchObject({
      name: 'Cold brew summer',
      brand_id: 'b1',
      budget: 150000,
      rights: { channels: ['instagram'], territories: ['worldwide'] },
    })
    expect(body.deliverables).toHaveLength(1)
  })

  it('invites a creator and proposes licence terms', async () => {
    const api = mockApi({
      ...base,
      'GET /workspaces/:id/ugc/campaigns/:c': {
        body: { data: { ...campaign(), participants: [participant()] } },
      },
      'GET /workspaces/:id/ugc/creators': {
        body: {
          data: [
            {
              id: 'c2',
              name: 'Ola Frame',
              email: 'ola@example.com',
              handle: null,
              country: null,
              languages: [],
              niches: [],
              portfolio_url: null,
              rate_note: null,
              notes: null,
              status: 'active',
              joined: false,
              created_at: '2026-12-16T09:00:00Z',
            },
          ],
        },
      },
      'POST /workspaces/:id/ugc/campaigns/:c/participants': {
        status: 201,
        body: { data: participant() },
      },
      'POST /workspaces/:id/ugc/campaigns/:c/licences': { status: 201, body: { data: {} } },
    })
    const { user } = renderApp(`/ugc-studio/campaigns/${campaign().id}?tab=creators`)

    await screen.findByRole('option', { name: 'Ola Frame' })
    await user.selectOptions(screen.getByLabelText('Creator'), 'c2')
    await user.type(screen.getByLabelText('Fee (USD)'), '300')
    await user.click(screen.getByRole('button', { name: 'Invite' }))
    await waitFor(() =>
      expect(api.calls.find((c) => c.route.endsWith('/participants'))?.body).toEqual({
        creator_id: 'c2',
        fee: 30000,
      }),
    )

    const panel = screen.getByRole('region', { name: 'Maya Lens' })
    expect(within(panel).getByText(/No licence yet/)).toBeInTheDocument()
    await user.click(within(panel).getByRole('button', { name: 'Propose terms' }))
    const dialog = await screen.findByRole('dialog', { name: 'Licence terms for Maya Lens' })
    expect(within(dialog).getByRole('checkbox', { name: 'Instagram' })).toBeChecked()
    await user.click(within(dialog).getByRole('button', { name: 'Send to the creator' }))
    await waitFor(() =>
      expect(api.calls.find((c) => c.route.endsWith('/licences'))?.body).toMatchObject({
        creator_id: 'c1',
        channels: ['instagram'],
        territories: ['worldwide'],
        signed_outside: false,
      }),
    )
  })

  it('lets a creator accept licence terms only after agreeing', async () => {
    const creatorOnly = fixtures.workspace({ roles: ['creator'], permissions: ['ugc.submit'] })
    const proposed = {
      id: 'l1',
      status: 'proposed' as const,
      current: false,
      channels: ['instagram'],
      territories: ['worldwide'],
      starts_on: '2026-12-16',
      ends_on: '2027-12-16',
      paid_usage: false,
      whitelisting: false,
      exclusive_until: null,
      edits_allowed: true,
      sublicensing: false,
      accepted_at: null,
      acceptance_method: null,
      evidence: null,
    }
    const api = mockApi({
      ...base,
      'GET /workspaces': { body: { data: [creatorOnly] } },
      'GET /workspaces/:id/ugc/my/campaigns/:c': {
        body: {
          data: {
            campaign: campaign({ budget: undefined }),
            participation: participant({ licences: [proposed] }),
          },
        },
      },
      'GET /workspaces/:id/ugc/campaigns/:c/deliverables': { body: { data: [] } },
      'POST /workspaces/:id/ugc/licences/:l/accept': { body: { data: proposed } },
    })
    const { user } = renderApp(`/ugc-studio/campaigns/${campaign().id}`)

    const accept = await screen.findByRole('button', { name: 'Accept these terms' })
    expect(screen.getByText('Worldwide')).toBeInTheDocument()
    await user.click(accept)
    expect(api.calls.some((c) => c.route.endsWith('/accept'))).toBe(false)
    await user.click(screen.getByRole('checkbox', { name: /exactly these terms/ }))
    await user.click(screen.getByRole('button', { name: 'Accept these terms' }))
    await waitFor(() => expect(api.calls.some((c) => c.route.endsWith('/l1/accept'))).toBe(true))
    expect(screen.getByRole('button', { name: 'Send' })).toHaveAttribute('aria-disabled', 'true')
  })

  it('shows what blocks approval and asks for changes with a message', async () => {
    const api = mockApi({
      ...base,
      'GET /workspaces/:id/ugc/deliverables/:d': {
        body: {
          data: deliverable({
            approval_problems: ['There is no current licence from this creator.'],
          }),
        },
      },
      'POST /workspaces/:id/ugc/deliverables/:d/request-changes': {
        body: { data: deliverable({ status: 'changes_requested' }) },
      },
    })
    const { user } = renderApp(`/ugc-studio/deliverables/${deliverable().id}`)

    expect(
      await screen.findByText('There is no current licence from this creator.'),
    ).toBeInTheDocument()
    expect(screen.getByRole('button', { name: 'Approve' })).toHaveAttribute('aria-disabled', 'true')
    expect(screen.getByRole('img', { name: 'pour.jpg' })).toBeInTheDocument()
    await user.click(screen.getByRole('button', { name: 'Request changes' }))
    const dialog = await screen.findByRole('dialog', { name: 'What should change?' })
    await user.type(within(dialog).getByLabelText('Message to the creator'), 'Show the label')
    await user.click(within(dialog).getByRole('button', { name: 'Request changes' }))
    await waitFor(() =>
      expect(api.calls.find((c) => c.route.endsWith('/request-changes'))?.body).toEqual({
        message: 'Show the label',
      }),
    )
  })

  it('has no detectable accessibility violations', async () => {
    mockApi({
      ...base,
      'GET /workspaces/:id/ugc/campaigns': {
        body: {
          data: [
            campaign(),
            campaign({ id: 'x2', name: 'Draft idea', status: 'draft', missing: ['budget'] }),
          ],
        },
      },
    })
    const { container } = renderApp('/ugc-studio')
    await screen.findByText('Draft idea')
    await expectNoA11yViolations(container)
  })
})
