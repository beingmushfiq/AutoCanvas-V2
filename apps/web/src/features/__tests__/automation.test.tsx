import { screen, waitFor, within } from '@testing-library/react'
import { describe, expect, it } from 'vitest'
import type { components } from '@autocanvas/api-client'
import { expectNoA11yViolations } from '../../test/axe.ts'
import { mockApi } from '../../test/mockApi.ts'
import { jsonResponse, renderApp } from '../../test/render.tsx'

type Workflow = components['schemas']['Workflow']
type Catalog = components['schemas']['AutomationCatalogResponse']['data']

const catalog: Catalog = {
  triggers: [
    {
      key: 'manual',
      label: 'Run manually',
      description: 'Someone presses Run.',
      conversation: false,
    },
    {
      key: 'comment.received',
      label: 'New comment',
      description: 'A new comment arrives.',
      conversation: true,
    },
  ],
  conditions: [{ key: 'text_contains', label: 'Text contains any of' }],
  actions: [
    {
      key: 'notify',
      label: 'Notify people',
      description: 'Sends a notification.',
      external: false,
      permission: ['workspace.view'],
      capability: null,
      conversation: false,
      ai: false,
    },
    {
      key: 'draft_reply',
      label: 'Draft a reply with AI',
      description: 'Drafts.',
      external: false,
      permission: ['inbox.moderate'],
      capability: null,
      conversation: true,
      ai: true,
    },
    {
      key: 'send_reply',
      label: 'Send the drafted reply',
      description: 'Posts publicly.',
      external: true,
      permission: ['inbox.moderate'],
      capability: 'comments.reply',
      conversation: true,
      ai: false,
    },
  ],
  modes: [
    { key: 'assistant', label: 'Assistant', description: 'Prepares and recommends.' },
    { key: 'copilot', label: 'Copilot', description: 'Runs routine steps.' },
    { key: 'autopilot', label: 'Autopilot', description: 'Runs allowlisted outside actions.' },
  ],
  recipes: [
    {
      key: 'faq-replies',
      name: 'Answer common questions',
      description: 'Draft and send replies once approved.',
      definition: {
        trigger: { type: 'comment.received' },
        actions: [{ type: 'draft_reply' }, { type: 'send_reply' }],
      },
    },
  ],
}

function workflow(overrides: Partial<Workflow> = {}): Workflow {
  return {
    id: 'w-1',
    name: 'Answer common questions',
    recipe: 'faq-replies',
    status: 'draft',
    mode: 'assistant',
    version: 1,
    definition: {
      trigger: { type: 'comment.received', config: {} },
      conditions: [],
      actions: [
        { type: 'draft_reply', config: {} },
        { type: 'send_reply', config: {} },
      ],
      guardrails: {},
      scope: { account_ids: ['a-1'] },
      autopilot_allowlist: [],
    },
    activated_by: null,
    activated_at: null,
    next_run_at: null,
    last_run: null,
    created_at: '2026-12-15T09:00:00Z',
    ...overrides,
  }
}

const overview = (workflows: Workflow[], extra: Record<string, unknown> = {}) => ({
  body: {
    data: { emergency_stop: null, paused_accounts: [], workflows, waiting_approvals: 0, ...extra },
  },
})
const base = {
  'GET /workspaces/:id/automation/catalog': { body: { data: catalog } },
  'GET /workspaces/:id/social-accounts': { body: { data: [] } },
}

describe('automation center', () => {
  it('shows what a workflow does and activates it in a chosen mode', async () => {
    const api = mockApi({
      ...base,
      'GET /workspaces/:id/automation': overview([workflow()]),
      'POST /workspaces/:id/automation/workflows/:wid/activate': (_r, body) =>
        jsonResponse(200, {
          data: workflow({ status: 'active', mode: (body as { mode: Workflow['mode'] }).mode }),
        }),
    })
    const { user } = renderApp('/automation')

    const card = await screen.findByRole('region', { name: 'Answer common questions' })
    expect(
      await within(card).findByText(
        'When: New comment → Draft a reply with AI → Send the drafted reply',
      ),
    ).toBeInTheDocument()
    await user.click(within(card).getByRole('button', { name: 'Activate' }))
    const dialog = await screen.findByRole('dialog', { name: 'Activate “Answer common questions”' })
    await user.selectOptions(within(dialog).getByLabelText('Mode'), 'autopilot')
    expect(within(dialog).getByText(/Nothing is allowlisted/)).toBeInTheDocument()
    await user.click(within(dialog).getByRole('button', { name: 'Activate' }))

    await waitFor(() =>
      expect(api.calls.find((c) => c.route.endsWith('/activate'))?.body).toEqual({
        mode: 'autopilot',
      }),
    )
  })

  it('asks before stopping every automation', async () => {
    const api = mockApi({
      ...base,
      'GET /workspaces/:id/automation': overview([]),
      'POST /workspaces/:id/automation/emergency-stop': overview([], {
        emergency_stop: '2026-12-15T10:00:00Z',
      }),
    })
    const { user } = renderApp('/automation')

    await user.click(await screen.findByRole('button', { name: 'Stop all automations' }))
    const dialog = await screen.findByRole('dialog', { name: 'Stop every automation now?' })
    expect(api.calls.some((c) => c.route.endsWith('/emergency-stop'))).toBe(false)
    await user.click(within(dialog).getByRole('button', { name: 'Stop all automations' }))
    await waitFor(() =>
      expect(api.calls.find((c) => c.route.endsWith('/emergency-stop'))?.body).toEqual({
        stopped: true,
      }),
    )
  })

  it('previews a dry run step by step', async () => {
    mockApi({
      ...base,
      'GET /workspaces/:id/automation': overview([workflow()]),
      'POST /workspaces/:id/automation/workflows/:wid/dry-run': {
        body: {
          data: {
            id: 'r-1',
            workflow: { id: 'w-1', name: 'Answer common questions' },
            trigger: 'comment.received',
            dry_run: true,
            status: 'completed',
            summary: 'Dry run: every step would run or wait for approval.',
            event: { title: 'Latest comment from Priya', text: 'What time do you open?' },
            resume_at: null,
            created_at: '2026-12-15T10:00:00Z',
            finished_at: '2026-12-15T10:00:00Z',
            version: 1,
            steps: [
              {
                id: 's-1',
                position: 0,
                action: 'draft_reply',
                label: 'Draft a reply with AI',
                external: false,
                status: 'skipped',
                decision: {
                  outcome: 'allow',
                  reasons: [],
                  checks: [{ key: 'budget', ok: true, detail: '0 of 200 credits used today.' }],
                  resume_at: null,
                },
                output: null,
                error: null,
                credits: 0,
                approved_by: null,
                finished_at: null,
              },
              {
                id: 's-2',
                position: 1,
                action: 'send_reply',
                label: 'Send the drafted reply',
                external: true,
                status: 'skipped',
                decision: {
                  outcome: 'approve',
                  reasons: ['Assistant mode: a person decides on actions outside AutoCanvas.'],
                  checks: [
                    {
                      key: 'autonomy',
                      ok: false,
                      detail: 'Assistant mode: a person decides on actions outside AutoCanvas.',
                    },
                  ],
                  resume_at: null,
                },
                output: null,
                error: null,
                credits: 0,
                approved_by: null,
                finished_at: null,
              },
            ],
          },
        },
      },
    })
    const { user } = renderApp('/automation')

    await user.click(await screen.findByRole('button', { name: 'Dry run' }))
    const dialog = await screen.findByRole('dialog', { name: 'Dry run' })
    expect(within(dialog).getByText('Would run')).toBeInTheDocument()
    expect(within(dialog).getByText('Would ask a person')).toBeInTheDocument()
    expect(within(dialog).getByText('Outside AutoCanvas')).toBeInTheDocument()
    expect(within(dialog).getByText('What time do you open?')).toBeInTheDocument()
  })

  it('shows the proposed reply before anyone approves it', async () => {
    const api = mockApi({
      ...base,
      'GET /workspaces/:id/automation': overview([], { waiting_approvals: 1 }),
      'GET /workspaces/:id/automation/approvals': {
        body: {
          data: [
            {
              id: 's-2',
              position: 1,
              action: 'send_reply',
              label: 'Send the drafted reply',
              external: true,
              status: 'waiting_approval',
              decision: {
                outcome: 'approve',
                reasons: ['Copilot mode: a person decides on actions outside AutoCanvas.'],
                checks: [],
                resume_at: null,
              },
              output: null,
              error: null,
              credits: 0,
              approved_by: null,
              finished_at: null,
              run_id: 'r-1',
              workflow: { id: 'w-1', name: 'Answer common questions' },
              event: { title: 'Comment from Priya' },
              preview: {
                comment: 'What time do you open?',
                reply: 'We open at 7am every day!',
                issues: [],
              },
            },
          ],
        },
      },
      'POST /workspaces/:id/automation/steps/:sid/approve': {
        body: {
          data: {
            id: 'r-1',
            workflow: { id: 'w-1', name: 'x' },
            trigger: 'comment.received',
            dry_run: false,
            status: 'completed',
            summary: null,
            event: {},
            resume_at: null,
            created_at: '2026-12-15T10:00:00Z',
            finished_at: null,
            version: 1,
            steps: [],
          },
        },
      },
    })
    const { user } = renderApp('/automation?tab=approvals')

    expect(await screen.findByText('We open at 7am every day!')).toBeInTheDocument()
    expect(screen.getByText('What time do you open?')).toBeInTheDocument()
    expect(screen.getByRole('tab', { name: 'Approvals (1)' })).toBeInTheDocument()
    await user.click(screen.getByRole('button', { name: 'Approve and run' }))
    await waitFor(() => expect(api.calls.some((c) => c.route.endsWith('/s-2/approve'))).toBe(true))
  })

  it('has no detectable accessibility violations', async () => {
    mockApi({
      ...base,
      'GET /workspaces/:id/automation': overview([
        workflow(),
        workflow({ id: 'w-2', name: 'Second', status: 'active' }),
      ]),
    })
    const { container } = renderApp('/automation')
    await screen.findByRole('region', { name: 'Second' })
    await expectNoA11yViolations(container)
  })
})

describe('workflow editor', () => {
  it('saves the definition and shows what the server rejected', async () => {
    let first = true
    const api = mockApi({
      ...base,
      'GET /workspaces/:id/people': { body: { data: [] } },
      'GET /workspaces/:id/ai/providers': { body: { data: [] } },
      'GET /workspaces/:id/automation': overview([]),
      'POST /workspaces/:id/automation/workflows': () => {
        if (first) {
          first = false
          return jsonResponse(422, {
            error: {
              code: 'validation_failed',
              message: 'The workflow has problems to fix.',
              details: {
                fields: {
                  'actions.0.type': ['Add "Draft a reply with AI" before sending a reply.'],
                },
              },
              request_id: 'req_1',
            },
          })
        }
        return jsonResponse(201, { data: workflow() })
      },
    })
    const { user, router } = renderApp('/automation/new')

    await user.type(await screen.findByLabelText('Workflow name'), 'Ping me')
    await user.click(screen.getByRole('button', { name: 'Save' }))
    expect(
      await screen.findByText('Add "Draft a reply with AI" before sending a reply.'),
    ).toBeInTheDocument()

    await user.click(screen.getByRole('button', { name: 'Save' }))
    await waitFor(() => expect(router.state.location.pathname).toBe('/automation'))
    const body = api.calls.filter((c) => c.route.endsWith('/automation/workflows')).at(-1)
      ?.body as {
      name: string
      definition: { trigger: { type: string }; actions: { type: string }[] }
    }
    expect(body.name).toBe('Ping me')
    expect(body.definition.trigger.type).toBe('manual')
    expect(body.definition.actions[0]?.type).toBe('notify')
  })
})
