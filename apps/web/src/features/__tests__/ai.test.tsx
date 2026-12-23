import { screen, waitFor, within } from '@testing-library/react'
import { describe, expect, it } from 'vitest'
import type { components } from '@autocanvas/api-client'
import { expectNoA11yViolations } from '../../test/axe.ts'
import { fixtures, mockApi } from '../../test/mockApi.ts'
import { jsonResponse, renderApp } from '../../test/render.tsx'

type AiProvider = components['schemas']['AiProvider']
type AiGeneration = components['schemas']['AiGeneration']

const providers: AiProvider[] = [
  {
    key: 'simulated',
    name: 'Simulated AI',
    is_simulated: true,
    model: 'simulated-text-v1',
    price: {
      input_usd_per_mtok: 1,
      output_usd_per_mtok: 5,
      source: 'AutoCanvas simulation',
      verified_at: '2026-12-15',
    },
    max_credits_per_run: 22,
    managed: { available: true, reason: null },
    byok: { supported: false, key: null },
  },
  {
    key: 'openai',
    name: 'OpenAI',
    is_simulated: false,
    model: null,
    price: null,
    max_credits_per_run: null,
    managed: { available: false, reason: 'No model is configured for this provider yet.' },
    byok: { supported: true, key: null },
  },
]

function generation(overrides: Partial<AiGeneration> = {}): AiGeneration {
  return {
    id: 'g-1',
    task_type: 'copy',
    status: 'completed',
    brand: { id: 'b-1', name: 'Northwind Coffee', profile_version: 1 },
    provider: 'simulated',
    provider_name: 'Simulated AI',
    is_simulated: true,
    model: 'simulated-text-v1',
    billing_route: 'managed',
    prompt_template: 'social-copy@1',
    instructions: 'Announce cold brew',
    max_length: 500,
    sources: [],
    reserved_credits: 22,
    charged_credits: 2,
    usage: {
      input_tokens: 300,
      output_tokens: 60,
      model: 'simulated-text-v1',
      cost_usd_micros: 600,
    },
    error: null,
    outputs: [
      {
        id: 'o-1',
        text: 'Cold brew is back at Northwind.',
        moderation_status: 'warning',
        issues: [
          {
            code: 'avoided_term',
            message: 'Uses “cheap”, which the brand avoids.',
            severity: 'warn',
            category: 'brand_voice',
          },
        ],
      },
    ],
    requested_by: 'Test Person',
    created_at: '2026-12-15T09:00:00Z',
    completed_at: '2026-12-15T09:00:02Z',
    ...overrides,
  }
}

const credits = (entries: unknown = null) => ({
  body: {
    data: {
      balance: 2498,
      monthly_allowance: 2500,
      credit_usd: 0.001,
      period: '2026-12',
      resets_at: '2027-01-01T00:00:00Z',
      low_credit_threshold: null,
      entries,
    },
  },
})

const studioRoutes = {
  'GET /workspaces/:id/brands': { body: { data: [fixtures.brand()] } },
  'GET /workspaces/:id/social-accounts': { body: { data: [] } },
  'GET /workspaces/:id/feed': {
    body: {
      data: [],
      meta: {
        next_cursor: null,
        has_more: false,
        ranking_version: null,
        coverage: { sources: 0, connected: 0, followed: 0, failing: 0 },
      },
    },
  },
  'GET /workspaces/:id/ai/providers': { body: { data: providers } },
  'GET /workspaces/:id/ai/image-providers': {
    body: {
      data: [
        {
          key: 'simulated',
          name: 'Simulated AI Image',
          is_simulated: true,
          model: 'simulated-image-v1',
          sizes: ['1024x1024', '1024x1536', '1536x1024'],
          price: {
            usd_per_image_micros: 40000,
            source: 'AutoCanvas simulation',
            verified_at: '2026-12-20',
          },
          credits_per_image: 40,
          managed: { available: true, reason: null },
          byok: { supported: false, key: null },
        },
      ],
    },
  },
  'GET /workspaces/:id/ai/images': { body: { data: [] } },
  'GET /workspaces/:id/ai/credits': credits(),
}

describe('AI studio', () => {
  it('generates with the chosen provider and shows how it was grounded and paid for', async () => {
    let created = false
    const api = mockApi({
      ...studioRoutes,
      'GET /workspaces/:id/ai/generations': () =>
        jsonResponse(200, { data: created ? [generation()] : [] }),
      'POST /workspaces/:id/ai/generations': () => {
        created = true
        return jsonResponse(202, {
          data: generation({ status: 'queued', outputs: [], charged_credits: 0 }),
        })
      },
    })
    const { user } = renderApp('/ai-studio')

    await screen.findByRole('option', { name: fixtures.brand().name })
    await user.selectOptions(screen.getByLabelText('Brand'), 'b-1')
    await user.type(screen.getByLabelText('Instructions'), 'Announce cold brew')
    expect(screen.getByText(/up to 22 credits are held/)).toBeInTheDocument()
    await user.click(screen.getByRole('button', { name: 'Generate' }))

    await waitFor(() =>
      expect(api.calls.some((c) => c.route.endsWith('/ai/generations') && c.body)).toBe(true),
    )
    expect(
      api.calls.find((c) => c.route.endsWith('/ai/generations') && c.body)?.body,
    ).toMatchObject({
      task_type: 'copy',
      brand_id: 'b-1',
      instructions: 'Announce cold brew',
      provider: 'simulated',
      billing_mode: 'auto',
      variants: 3,
    })
    const request = api.fetch.mock.calls
      .map(([input]) => input)
      .find(
        (r) => typeof r !== 'string' && r.method === 'POST' && r.url.endsWith('/ai/generations'),
      )
    expect(typeof request !== 'string' && request?.headers.get('Idempotency-Key')).toMatch(
      /^[0-9a-f-]{36}$/,
    )

    expect(await screen.findByText('Cold brew is back at Northwind.')).toBeInTheDocument()
    expect(screen.getByText('brand profile version 1')).toBeInTheDocument()
    expect(screen.getByText('2 credits charged')).toBeInTheDocument()
    expect(screen.getByText(/Uses “cheap”/)).toBeInTheDocument()
  })

  it("explains why a provider can't be paid with credits", async () => {
    mockApi({ ...studioRoutes, 'GET /workspaces/:id/ai/generations': { body: { data: [] } } })
    const { user } = renderApp('/ai-studio')

    await screen.findByRole('option', { name: 'OpenAI' })
    await user.selectOptions(screen.getByLabelText('AI provider'), 'openai')
    expect(screen.getByText('No model is configured for this provider yet.')).toBeInTheDocument()
  })

  it('opens a generated option as a new draft', async () => {
    mockApi({
      ...studioRoutes,
      'GET /workspaces/:id/ai/generations': { body: { data: [generation()] } },
    })
    const { user, router } = renderApp('/ai-studio')

    await user.click(await screen.findByRole('button', { name: 'Use in new post' }))
    await waitFor(() => expect(router.state.location.pathname).toBe('/content/new'))
    expect(await screen.findByLabelText('Post text')).toHaveValue('Cold brew is back at Northwind.')
    expect(screen.getByLabelText('Internal title')).toHaveValue('AI draft: Announce cold brew')
  })

  it('shows blocked moderation status and supports switching to images tab', async () => {
    mockApi({
      ...studioRoutes,
      'GET /workspaces/:id/ai/generations': {
        body: {
          data: [
            generation({
              outputs: [
                {
                  id: 'o-b',
                  text: 'Blocked text example.',
                  moderation_status: 'blocked',
                  issues: [
                    {
                      code: 'moderation_flagged',
                      message: 'Flagged by safety moderation.',
                      severity: 'block',
                      category: 'moderation',
                    },
                  ],
                },
              ],
            }),
          ],
        },
      },
    })
    const { user } = renderApp('/ai-studio')
    expect(await screen.findByText('Blocked by policy')).toBeInTheDocument()
    await user.click(screen.getByRole('tab', { name: 'Images' }))
    expect(await screen.findByLabelText('Image prompt')).toBeInTheDocument()
  })

  it('has no detectable accessibility violations', async () => {
    mockApi({
      ...studioRoutes,
      'GET /workspaces/:id/ai/generations': {
        body: { data: [generation(), generation({ id: 'g-2', instructions: 'Second' })] },
      },
    })
    const { container } = renderApp('/ai-studio')
    await screen.findByText('Cold brew is back at Northwind.')
    await expectNoA11yViolations(container)
  })
})

describe('AI settings', () => {
  it('shows the balance and ledger, and saves a key without ever showing it', async () => {
    let saved = false
    const withKey = providers.map((p) =>
      p.key === 'openai'
        ? {
            ...p,
            byok: {
              supported: true,
              key: {
                hint: '…3456',
                status: 'valid' as const,
                last_tested_at: '2026-12-15T09:00:00Z',
                last_error: null,
              },
            },
          }
        : p,
    )
    const api = mockApi({
      'GET /workspaces/:id/ai/providers': () =>
        jsonResponse(200, { data: saved ? withKey : providers }),
      'GET /workspaces/:id/ai/credits': credits([
        {
          id: 'l-2',
          type: 'charge',
          credits: -2,
          balance_after: 2498,
          generation_id: 'g-1',
          provider: 'simulated',
          model: 'simulated-text-v1',
          billing_route: 'managed',
          quantity: { input_tokens: 300, output_tokens: 60 },
          amount_usd_micros: 600,
          note: null,
          created_at: '2026-12-15T09:00:02Z',
        },
        {
          id: 'l-1',
          type: 'grant',
          credits: 2500,
          balance_after: 2500,
          generation_id: null,
          provider: null,
          model: null,
          billing_route: null,
          quantity: null,
          amount_usd_micros: null,
          note: 'Monthly trial allowance',
          created_at: '2026-12-01T00:00:00Z',
        },
      ]),
      'PUT /workspaces/:id/ai/keys/:provider': () => {
        saved = true
        return jsonResponse(200, { data: withKey })
      },
    })
    const { user } = renderApp('/settings?tab=ai')

    expect(await screen.findByText('2,498 of 2,500 credits left this month')).toBeInTheDocument()
    const ledger = screen.getByRole('table', { name: 'Credit history' })
    expect(within(ledger).getByText('Monthly allowance')).toBeInTheDocument()
    expect(within(ledger).getByText('-2')).toBeInTheDocument()

    const field = screen.getByLabelText('OpenAI API key')
    expect(field).toHaveAttribute('type', 'password')
    await user.type(field, 'sk-secret-abcdef123456')
    await user.click(screen.getByRole('button', { name: 'Save and test' }))

    await waitFor(() =>
      expect(api.calls.find((c) => c.route.endsWith('/ai/keys/openai'))?.body).toEqual({
        api_key: 'sk-secret-abcdef123456',
      }),
    )
    expect(await screen.findByText('Key …3456 works')).toBeInTheDocument()
    expect(screen.queryByDisplayValue('sk-secret-abcdef123456')).not.toBeInTheDocument()
  })
})
