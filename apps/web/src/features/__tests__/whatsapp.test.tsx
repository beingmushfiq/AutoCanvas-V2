import { screen, waitFor, within } from '@testing-library/react'
import { describe, expect, it } from 'vitest'
import type { components } from '@autocanvas/api-client'
import { expectNoA11yViolations } from '../../test/axe.ts'
import { fixtures, mockApi } from '../../test/mockApi.ts'
import { jsonResponse, renderApp } from '../../test/render.tsx'

type Conversation = components['schemas']['WaConversationData']

const number = {
  id: 'n1',
  display_number: '+1 555 0100',
  verified_name: 'Northwind',
  quality_rating: 'GREEN' as const,
  messaging_tier: 'TIER_1K',
  daily_limit: 1000,
  status: 'active' as const,
  brand_id: null,
  account: {
    id: 'a1',
    name: 'Northwind',
    provider: 'simulated' as const,
    status: 'connected',
    simulated: true,
  },
}
const overview = {
  numbers: [number],
  provider: 'simulated',
  last_30_days: {
    received: 4,
    sent_by_status: { delivered: 3 },
    sent_by_category: { service: 3 },
    handoffs: 1,
    opt_outs: 1,
  },
  open_conversations: 1,
  needs_review: 0,
  policy_version: '2026-12',
}
const contact = {
  id: 'c1',
  wa_id: '447700900123',
  name: 'Priya',
  tags: [],
  language: null,
  suppressed: false,
  consent: { marketing: 'granted' as const },
}

function conversation(overrides: Partial<Conversation> = {}): Conversation {
  return {
    id: '01900000-0000-7000-8000-0000000000c9',
    status: 'open',
    control: 'human',
    review_reason: null,
    unread: 0,
    assigned_to: null,
    contact,
    number: { id: 'n1', display_number: '+1 555 0100' },
    window_open_until: '2099-01-01T10:00:00Z',
    last_message: { body: 'Do you deliver?', direction: 'in', at: '2026-12-17T09:00:00Z' },
    last_message_at: '2026-12-17T09:00:00Z',
    messages: [
      {
        id: 'm1',
        direction: 'in',
        kind: 'text',
        body: 'Do you deliver?',
        category: 'service',
        origin: 'customer',
        status: 'received',
        error: null,
        sent_by: null,
        at: '2026-12-17T09:00:00Z',
      },
    ],
    flow: null,
    ...overrides,
  }
}

const template = {
  id: 't1',
  account_id: 'a1',
  name: 'order_update',
  language: 'en',
  category: 'utility' as const,
  body: 'Hi {{1}}, your order is on its way.',
  variable_count: 1,
  example: ['Priya'],
  status: 'approved' as const,
  rejection_reason: null,
  version: 1,
  submitted_at: null,
}

function base(c: Conversation = conversation()) {
  return {
    'GET /workspaces/:id/whatsapp': { body: { data: overview } },
    'GET /workspaces/:id/whatsapp/conversations': { body: { data: [c] } },
    'GET /workspaces/:id/whatsapp/conversations/:c': { body: { data: c } },
    'GET /workspaces/:id/whatsapp/templates': { body: { data: [template] } },
    'GET /workspaces/:id/people': { body: { data: [] } },
  }
}

describe('whatsapp', () => {
  it('explains when the service is switched off', async () => {
    mockApi({ 'GET /workspaces': { body: { data: [fixtures.workspace({ features: [] })] } } })
    renderApp('/whatsapp')
    expect(await screen.findByText("WhatsApp isn't switched on here")).toBeInTheDocument()
  })

  it('replies inside the 24-hour window', async () => {
    const api = mockApi({
      ...base(),
      'POST /workspaces/:id/whatsapp/conversations/:c/messages': {
        status: 201,
        body: { data: conversation() },
      },
    })
    const { user } = renderApp('/whatsapp')

    expect(await screen.findByRole('heading', { name: 'Priya' })).toBeInTheDocument()
    expect(screen.getByText(/Free-text replies are possible until/)).toBeInTheDocument()
    expect(
      screen.getByText('A simulated number is connected: nothing is sent to real phones.'),
    ).toBeInTheDocument()
    await user.type(screen.getByLabelText('Reply'), 'Yes, every weekday.')
    await user.click(screen.getByRole('button', { name: 'Send' }))
    await waitFor(() =>
      expect(api.calls.find((c) => c.route.endsWith('/messages'))?.body).toEqual({
        kind: 'text',
        body: 'Yes, every weekday.',
      }),
    )
  })

  it('offers only templates once the window has closed', async () => {
    const api = mockApi({
      ...base(conversation({ window_open_until: null })),
      'POST /workspaces/:id/whatsapp/conversations/:c/messages': {
        status: 201,
        body: { data: conversation() },
      },
    })
    const { user } = renderApp('/whatsapp')

    expect(
      await screen.findByText('The 24-hour reply window is closed: send an approved template.'),
    ).toBeInTheDocument()
    await user.type(screen.getByLabelText('Reply'), 'Hello')
    expect(screen.getByRole('button', { name: 'Send' })).toHaveAttribute('aria-disabled', 'true')
    await user.click(screen.getByRole('button', { name: 'Template' }))
    await user.selectOptions(screen.getByLabelText('Template'), 't1')
    await user.type(screen.getByLabelText('Value for 1'), 'Sam')
    expect(screen.getByText('Hi Sam, your order is on its way.')).toBeInTheDocument()
    await user.click(screen.getByRole('button', { name: 'Send' }))
    await waitFor(() =>
      expect(api.calls.find((c) => c.route.endsWith('/messages'))?.body).toEqual({
        kind: 'template',
        template_id: 't1',
        variables: ['Sam'],
      }),
    )
  })

  it('flags a possible opt-out for a person to review', async () => {
    const api = mockApi({
      ...base(
        conversation({
          review_reason: 'This may be a request to stop messages. Check and suppress if so.',
        }),
      ),
      'PATCH /workspaces/:id/whatsapp/conversations/:c': { body: { data: conversation() } },
    })
    const { user } = renderApp('/whatsapp')

    expect(await screen.findByText(/may be a request to stop messages/)).toBeInTheDocument()
    expect(screen.getByRole('button', { name: 'Hand back to automation' })).toHaveAttribute(
      'aria-disabled',
      'true',
    )
    await user.click(screen.getByRole('button', { name: 'Mark reviewed' }))
    await waitFor(() =>
      expect(api.calls.find((c) => c.route.startsWith('PATCH'))?.body).toEqual({
        review_done: true,
      }),
    )
  })

  it('needs evidence when recording consent', async () => {
    mockApi({
      ...base(),
      'GET /workspaces/:id/whatsapp/contacts': { body: { data: [contact] } },
      'GET /workspaces/:id/whatsapp/contacts/:c': {
        body: { data: { ...contact, consent_history: [] } },
      },
      'POST /workspaces/:id/whatsapp/contacts/:c/consent': () =>
        jsonResponse(422, {
          error: {
            code: 'validation_failed',
            message: 'The consent record has problems to fix.',
            details: {
              fields: {
                evidence: [
                  'Say where the proof of consent is kept (form id, signed paper, recording).',
                ],
              },
            },
            request_id: 'r',
          },
        }),
    })
    const { user } = renderApp('/whatsapp?tab=contacts')

    await user.click(await screen.findByRole('button', { name: 'Details' }))
    const dialog = await screen.findByRole('dialog', { name: 'Priya' })
    await user.click(within(dialog).getByRole('button', { name: 'Save consent' }))
    expect(
      await within(dialog).findByText(/Say where the proof of consent is kept/),
    ).toBeInTheDocument()
  })

  it('shows who a campaign will reach before sending', async () => {
    const campaign = {
      id: 'k1',
      name: 'Spring',
      phone_number_id: 'n1',
      status: 'draft' as const,
      audience_tags: [],
      variables: ['friend'],
      summary: null,
      launched_at: null,
      template: { ...template, category: 'marketing' },
      delivery: {},
      preview: {
        eligible: 2,
        no_consent: 1,
        suppressed: 1,
        recently_messaged: 0,
        invalid: 0,
        sample: [],
      },
    }
    const api = mockApi({
      ...base(),
      'GET /workspaces/:id/whatsapp/campaigns': { body: { data: [campaign] } },
      'POST /workspaces/:id/whatsapp/campaigns/:k/launch': {
        body: { data: { ...campaign, status: 'sent' } },
      },
    })
    const { user } = renderApp('/whatsapp?tab=campaigns')

    await user.click(await screen.findByRole('button', { name: 'Review and send' }))
    const dialog = await screen.findByRole('dialog', { name: 'Send "Spring"?' })
    expect(within(dialog).getByText('No consent')).toBeInTheDocument()
    await user.click(within(dialog).getByRole('button', { name: 'Send to 2 people' }))
    await waitFor(() => expect(api.calls.some((c) => c.route.endsWith('/launch'))).toBe(true))
  })

  it('has no detectable accessibility violations', async () => {
    mockApi(base())
    const { container } = renderApp('/whatsapp')
    await screen.findByRole('heading', { name: 'Priya' })
    await expectNoA11yViolations(container)
  })
})
