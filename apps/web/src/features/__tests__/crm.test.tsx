import { screen, waitFor, within } from '@testing-library/react'
import { describe, expect, it } from 'vitest'
import type { components } from '@autocanvas/api-client'
import { expectNoA11yViolations } from '../../test/axe.ts'
import { fixtures, mockApi } from '../../test/mockApi.ts'
import { jsonResponse, renderApp } from '../../test/render.tsx'

type Contact = components['schemas']['CrmContact']
type Detail = components['schemas']['CrmContactDetail']

const WS_ID = '01900000-0000-7000-8000-0000000000a1'

function contact(overrides: Partial<Contact> = {}): Contact {
  return {
    id: '01900000-0000-7000-8000-00000000c001',
    full_name: 'Nusrat Jahan',
    email: 'nusrat@example.com',
    phone: null,
    lifecycle: 'customer',
    source: 'whatsapp',
    score: 82,
    consent_marketing: true,
    created_at: '2026-12-01T09:00:00Z',
    ...overrides,
  }
}

function detail(): Detail {
  return {
    ...contact(),
    identities: [
      {
        id: '01900000-0000-7000-8000-00000000d001',
        channel: 'whatsapp',
        external_id: '8801711000001',
      },
    ],
    deals: [],
    timeline: [
      {
        id: '01900000-0000-7000-8000-00000000e001',
        contact_id: contact().id,
        type: 'whatsapp_message',
        source: 'whatsapp',
        summary: 'Asked about a monthly beans subscription',
        occurred_at: '2026-12-20T10:00:00Z',
      },
    ],
  }
}

const routes = {
  'GET /workspaces': { body: { data: [fixtures.workspace({ id: WS_ID, features: ['crm'] })] } },
  'GET /workspaces/:id/crm/contacts': { body: { data: [contact()] } },
  'GET /workspaces/:id/crm/contacts/:cid': { body: { data: detail() } },
}

describe('crm', () => {
  it('lists contacts and shows a chosen contact with their history in plain words', async () => {
    mockApi(routes)
    const { user, container } = renderApp('/crm')

    const row = await screen.findByRole('button', { name: 'Nusrat Jahan' })
    expect(row).toHaveTextContent('Customer')
    expect(row).toHaveTextContent('Score 82')
    await user.click(row)

    const history = await screen.findByRole('region', { name: 'History' })
    expect(
      within(history).getByText('Asked about a monthly beans subscription'),
    ).toBeInTheDocument()
    expect(within(history).getByText('WhatsApp message')).toBeInTheDocument()
    expect(screen.getByText('WhatsApp')).toBeInTheDocument() // linked channel, not "whatsapp: 8801…"
    await expectNoA11yViolations(container)
  })

  it('adds a contact from the dialog and opens it', async () => {
    const created = contact({
      id: '01900000-0000-7000-8000-00000000c002',
      full_name: 'Tanvir Ahmed',
      email: null,
    })
    const api = mockApi({
      ...routes,
      'POST /workspaces/:id/crm/contacts': () => jsonResponse(201, { data: created }),
    })
    const { user } = renderApp('/crm')

    await user.click(await screen.findByRole('button', { name: 'Add contact' }))
    const dialog = await screen.findByRole('dialog', { name: 'Add contact' })
    await user.type(within(dialog).getByLabelText(/Full name/), 'Tanvir Ahmed')
    await user.click(within(dialog).getByRole('button', { name: 'Add contact' }))

    await waitFor(() => expect(screen.queryByRole('dialog')).not.toBeInTheDocument())
    expect(
      api.calls.find((c) => c.route.endsWith('/crm/contacts') && c.route.startsWith('POST'))?.body,
    ).toEqual({
      full_name: 'Tanvir Ahmed',
      email: null,
      phone: null,
    })
  })
})
