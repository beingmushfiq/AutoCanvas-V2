import { useQuery } from '@tanstack/react-query'
import { OctagonX, Play, Workflow as WorkflowIcon } from 'lucide-react'
import { useState } from 'react'
import { useTranslation } from 'react-i18next'
import { Link, useNavigate, useSearchParams } from 'react-router'
import { PageHeader } from '../../app/pages/PageHeader.tsx'
import { EmptyState } from '../../components/states/EmptyState.tsx'
import { LoadingState } from '../../components/states/LoadingState.tsx'
import { Button } from '../../components/ui/Button.tsx'
import { Card } from '../../components/ui/Card.tsx'
import { Dialog } from '../../components/ui/Dialog.tsx'
import { FormAlert } from '../../components/ui/FormAlert.tsx'
import { NativeSelect } from '../../components/ui/NativeSelect.tsx'
import { Notice } from '../../components/ui/Notice.tsx'
import { StatusBadge } from '../../components/ui/StatusBadge.tsx'
import { Tabs } from '../../components/ui/Tabs.tsx'
import { api, unwrap } from '../../lib/api.ts'
import { useDocumentTitle } from '../../lib/hooks/useDocumentTitle.ts'
import { useWorkspace } from '../workspaces/workspaceStore.ts'
import {
  automationKeys,
  useAutomationAction,
  useAutomationOverview,
  useCatalog,
  useWorkspaceAccounts,
  type RunDetail,
  type Workflow,
} from './automationApi.ts'
import { RunStatus, RunView } from './RunView.tsx'

const TABS = ['workflows', 'approvals', 'runs', 'recipes'] as const

/** Automation Center (Design.md §4.10, AUTOMATION.md §6). */
export function AutomationPage() {
  const { t } = useTranslation()
  useDocumentTitle(t('nav.modules.automation.label'))
  const { active, can } = useWorkspace()
  const [params, setParams] = useSearchParams()
  const tab = (TABS as readonly string[]).includes(params.get('tab') ?? '')
    ? (params.get('tab') as string)
    : 'workflows'
  const overview = useAutomationOverview(active.id)
  const action = useAutomationAction(active.id)
  const [confirmStop, setConfirmStop] = useState(false)
  const manage = can('automation.manage')
  const stopped = overview.data?.emergency_stop ?? null

  return (
    <div className="page-frame">
      <PageHeader
        title={t('nav.modules.automation.label')}
        description={t('automation.description')}
        actions={
          manage ? (
            <>
              {stopped ? (
                <Button
                  size="sm"
                  loading={action.isPending}
                  onClick={() =>
                    action.mutate(async () =>
                      unwrap(
                        await api.POST('/workspaces/{workspaceId}/automation/emergency-stop', {
                          params: { path: { workspaceId: active.id } },
                          body: { stopped: false },
                        }),
                      ),
                    )
                  }
                >
                  {t('automation.resumeAll')}
                </Button>
              ) : (
                // The emergency stop stays in reach but doesn't shout; it still asks before acting.
                <Button
                  size="sm"
                  variant="ghost"
                  className="text-danger hover:text-danger"
                  icon={<OctagonX aria-hidden className="size-4" />}
                  onClick={() => setConfirmStop(true)}
                >
                  {t('automation.stopAll')}
                </Button>
              )}
              <Button asChild size="sm" variant="primary">
                <Link to="/automation/new">{t('automation.newWorkflow')}</Link>
              </Button>
            </>
          ) : undefined
        }
      />
      {stopped && (
        <div className="mb-4">
          <Notice tone="warning">
            {t('automation.stoppedNotice', { time: new Date(stopped).toLocaleString() })}
          </Notice>
        </div>
      )}
      <FormAlert error={action.error} />
      <Tabs
        label={t('nav.modules.automation.label')}
        value={tab}
        onValueChange={(v) => setParams(v === 'workflows' ? {} : { tab: v }, { replace: true })}
        tabs={TABS.map((k) => ({
          value: k,
          label:
            k === 'approvals' && overview.data?.waiting_approvals
              ? `${t('automation.tabs.approvals')} (${overview.data.waiting_approvals})`
              : t(`automation.tabs.${k}`),
          content:
            k !== tab ? null : k === 'workflows' ? (
              <WorkflowList />
            ) : k === 'approvals' ? (
              <Approvals />
            ) : k === 'runs' ? (
              <Runs />
            ) : (
              <RecipeLibrary />
            ),
        }))}
      />
      <Dialog
        open={confirmStop}
        onOpenChange={setConfirmStop}
        title={t('automation.stopTitle')}
        description={t('automation.stopBody')}
        footer={
          <>
            <Button variant="ghost" onClick={() => setConfirmStop(false)}>
              {t('common.cancel')}
            </Button>
            <Button
              variant="danger"
              loading={action.isPending}
              onClick={() =>
                action.mutate(
                  async () =>
                    unwrap(
                      await api.POST('/workspaces/{workspaceId}/automation/emergency-stop', {
                        params: { path: { workspaceId: active.id } },
                        body: { stopped: true },
                      }),
                    ),
                  { onSuccess: () => setConfirmStop(false) },
                )
              }
            >
              {t('automation.stopAll')}
            </Button>
          </>
        }
      />
    </div>
  )
}

function WorkflowList() {
  const { t } = useTranslation()
  const { active, can } = useWorkspace()
  const overview = useAutomationOverview(active.id)
  const catalog = useCatalog(active.id)
  const accounts = useWorkspaceAccounts(active.id)
  const action = useAutomationAction(active.id)
  const [dry, setDry] = useState<RunDetail | null>(null)
  const [activating, setActivating] = useState<Workflow | null>(null)
  const [mode, setMode] = useState('assistant')
  const manage = can('automation.manage')
  const label = (key: string, list: 'triggers' | 'actions') =>
    catalog.data?.[list].find((x) => x.key === key)?.label ?? key
  const path = (id: string) => ({ params: { path: { workspaceId: active.id, workflowId: id } } })

  if (overview.isPending) return <LoadingState />
  const workflows = overview.data?.workflows ?? []
  const paused = new Set(overview.data?.paused_accounts ?? [])

  return (
    <div className="grid gap-5 lg:grid-cols-[minmax(0,1fr)_18rem]">
      <div className="flex flex-col gap-3">
        {workflows.length === 0 && (
          <EmptyState
            icon={WorkflowIcon}
            title={t('automation.emptyTitle')}
            body={t('automation.emptyBody')}
          />
        )}
        {workflows.map((w) => (
          <section
            key={w.id}
            aria-labelledby={`wf-${w.id}`}
            className="flex flex-col gap-2 rounded-card border border-border bg-surface p-4"
          >
            <div className="flex flex-wrap items-center justify-between gap-2">
              <h2 id={`wf-${w.id}`} className="font-medium">
                {w.name}
              </h2>
              <div className="flex items-center gap-2">
                <StatusBadge tone={w.status === 'active' ? 'success' : 'info'}>
                  {t(`automation.wfStatus.${w.status}`)}
                </StatusBadge>
                <span className="rounded-full border border-border px-2 py-0.5 text-xs">
                  {t(`automation.mode.${w.mode}`)}
                </span>
              </div>
            </div>
            {w.definition && (
              <p className="text-sm text-fg-muted">
                {t('automation.when', { trigger: label(w.definition.trigger.type, 'triggers') })} →{' '}
                {w.definition.actions.map((a) => label(a.type, 'actions')).join(' → ')}
              </p>
            )}
            {w.last_run && (
              <p className="text-xs text-fg-muted">
                {t('automation.lastRun')}: {w.last_run.summary ?? ''}{' '}
                <RunStatus status={w.last_run.status} />
              </p>
            )}
            {manage && (
              <div className="flex flex-wrap gap-2 pt-1">
                {w.status === 'active' ? (
                  <Button
                    size="sm"
                    onClick={() =>
                      action.mutate(async () =>
                        unwrap(
                          await api.POST(
                            '/workspaces/{workspaceId}/automation/workflows/{workflowId}/pause',
                            path(w.id),
                          ),
                        ),
                      )
                    }
                  >
                    {t('automation.pause')}
                  </Button>
                ) : (
                  <Button
                    size="sm"
                    variant="primary"
                    onClick={() => {
                      setMode(w.mode)
                      setActivating(w)
                    }}
                  >
                    {t('automation.activate')}
                  </Button>
                )}
                <Button
                  size="sm"
                  onClick={() =>
                    action.mutate(
                      async () =>
                        unwrap(
                          await api.POST(
                            '/workspaces/{workspaceId}/automation/workflows/{workflowId}/dry-run',
                            path(w.id),
                          ),
                        ).data,
                      { onSuccess: (r) => setDry(r as RunDetail) },
                    )
                  }
                >
                  {t('automation.dryRun')}
                </Button>
                {w.status === 'active' &&
                  w.definition &&
                  ['manual', 'schedule'].includes(w.definition.trigger.type) && (
                    <Button
                      size="sm"
                      icon={<Play aria-hidden className="size-4" />}
                      onClick={() =>
                        action.mutate(async () =>
                          unwrap(
                            await api.POST(
                              '/workspaces/{workspaceId}/automation/workflows/{workflowId}/run',
                              path(w.id),
                            ),
                          ),
                        )
                      }
                    >
                      {t('automation.runNow')}
                    </Button>
                  )}
                <Button asChild size="sm" variant="ghost">
                  <Link to={`/automation/${w.id}`}>{t('automation.edit')}</Link>
                </Button>
              </div>
            )}
          </section>
        ))}
        <FormAlert error={action.error} />
      </div>

      <Card title={t('automation.accounts')}>
        <p className="mb-3 text-xs text-fg-muted">{t('automation.accountsNote')}</p>
        <ul className="flex flex-col gap-2 text-sm">
          {accounts.data?.map((a) => (
            <li key={a.id} className="flex items-center justify-between gap-2">
              <span>{a.display_name}</span>
              {manage ? (
                <Button
                  size="sm"
                  variant="ghost"
                  onClick={() =>
                    action.mutate(async () =>
                      unwrap(
                        await api.POST(
                          '/workspaces/{workspaceId}/automation/accounts/{socialAccountId}/pause',
                          {
                            params: { path: { workspaceId: active.id, socialAccountId: a.id } },
                            body: { paused: !paused.has(a.id) },
                          },
                        ),
                      ),
                    )
                  }
                >
                  {paused.has(a.id) ? t('automation.resume') : t('automation.pause')}
                </Button>
              ) : paused.has(a.id) ? (
                <span className="text-xs text-warning">{t('automation.paused')}</span>
              ) : null}
            </li>
          ))}
        </ul>
      </Card>

      <Dialog
        open={dry !== null}
        onOpenChange={(o) => !o && setDry(null)}
        title={t('automation.dryRunTitle')}
        description={t('automation.dryRunBody')}
        className="w-[min(40rem,calc(100vw-2rem))]"
      >
        {dry && <RunView run={dry} />}
      </Dialog>
      <Dialog
        open={activating !== null}
        onOpenChange={(o) => !o && setActivating(null)}
        title={t('automation.activateTitle', { name: activating?.name ?? '' })}
        footer={
          <>
            <Button variant="ghost" onClick={() => setActivating(null)}>
              {t('common.cancel')}
            </Button>
            <Button
              variant="primary"
              loading={action.isPending}
              onClick={() =>
                activating &&
                action.mutate(
                  async () =>
                    unwrap(
                      await api.POST(
                        '/workspaces/{workspaceId}/automation/workflows/{workflowId}/activate',
                        { ...path(activating.id), body: { mode: mode as 'assistant' } },
                      ),
                    ),
                  { onSuccess: () => setActivating(null) },
                )
              }
            >
              {t('automation.activate')}
            </Button>
          </>
        }
      >
        <div className="flex flex-col gap-3">
          <NativeSelect
            label={t('automation.modeLabel')}
            value={mode}
            onChange={(e) => setMode(e.target.value)}
            options={(catalog.data?.modes ?? []).map((m) => ({ value: m.key, label: m.label }))}
          />
          <p className="text-sm text-fg-muted">
            {catalog.data?.modes.find((m) => m.key === mode)?.description}
          </p>
          {mode === 'autopilot' &&
            (activating?.definition?.autopilot_allowlist?.length ?? 0) === 0 && (
              <Notice>{t('automation.noAllowlist')}</Notice>
            )}
          <p className="text-xs text-fg-muted">{t('automation.activateNote')}</p>
          <FormAlert error={action.error} />
        </div>
      </Dialog>
    </div>
  )
}

function Approvals() {
  const { t } = useTranslation()
  const { active } = useWorkspace()
  const action = useAutomationAction(active.id)
  const approvals = useQuery({
    queryKey: automationKeys.approvals(active.id),
    queryFn: async () =>
      unwrap(
        await api.GET('/workspaces/{workspaceId}/automation/approvals', {
          params: { path: { workspaceId: active.id } },
        }),
      ).data,
  })
  if (approvals.isPending) return <LoadingState />
  if ((approvals.data ?? []).length === 0)
    return (
      <EmptyState
        icon={WorkflowIcon}
        title={t('automation.noApprovalsTitle')}
        body={t('automation.noApprovalsBody')}
      />
    )
  const step = (id: string) => ({ params: { path: { workspaceId: active.id, stepId: id } } })

  return (
    <ul className="flex flex-col gap-3">
      <FormAlert error={action.error} />
      {approvals.data?.map((a) => (
        <li
          key={a.id}
          className="flex flex-col gap-2 rounded-card border border-border bg-surface p-4"
        >
          <p className="text-sm">
            <span className="font-medium">{a.workflow.name}</span>{' '}
            <span className="text-fg-muted">{t('automation.wantsTo', { action: a.label })}</span>
          </p>
          {a.preview.comment && (
            <div className="rounded-control bg-surface-muted p-3 text-sm">
              <p className="mb-1 text-xs font-medium text-fg-muted">{a.event.title}</p>
              <p className="whitespace-pre-wrap">{a.preview.comment}</p>
            </div>
          )}
          {a.preview.reply && (
            <div className="rounded-control border border-border p-3 text-sm">
              <p className="mb-1 text-xs font-medium text-fg-muted">
                {t('automation.proposedReply')}
              </p>
              <p className="whitespace-pre-wrap">{a.preview.reply}</p>
              {(a.preview.issues ?? []).map((i) => (
                <p key={i.code} className="mt-1 text-xs text-warning">
                  {i.message}
                </p>
              ))}
            </div>
          )}
          {a.decision && a.decision.reasons.length > 0 && (
            <p className="text-xs text-fg-muted">
              {t('automation.whyWaiting', { reasons: a.decision.reasons.join(' ') })}
            </p>
          )}
          <div className="flex gap-2">
            <Button
              variant="primary"
              size="sm"
              loading={action.isPending}
              onClick={() =>
                action.mutate(async () =>
                  unwrap(
                    await api.POST(
                      '/workspaces/{workspaceId}/automation/steps/{stepId}/approve',
                      step(a.id),
                    ),
                  ),
                )
              }
            >
              {t('automation.approve')}
            </Button>
            <Button
              variant="ghost"
              size="sm"
              onClick={() =>
                action.mutate(async () =>
                  unwrap(
                    await api.POST(
                      '/workspaces/{workspaceId}/automation/steps/{stepId}/reject',
                      step(a.id),
                    ),
                  ),
                )
              }
            >
              {t('automation.decline')}
            </Button>
          </div>
        </li>
      ))}
    </ul>
  )
}

function Runs() {
  const { t, i18n } = useTranslation()
  const { active } = useWorkspace()
  const [open, setOpen] = useState<string | null>(null)
  const runs = useQuery({
    queryKey: automationKeys.runs(active.id),
    queryFn: async () =>
      unwrap(
        await api.GET('/workspaces/{workspaceId}/automation/runs', {
          params: { path: { workspaceId: active.id } },
        }),
      ).data,
    refetchInterval: 15_000,
  })
  const detail = useQuery({
    queryKey: ['workspaces', active.id, 'automation', 'run', open],
    enabled: open !== null,
    queryFn: async () =>
      unwrap(
        await api.GET('/workspaces/{workspaceId}/automation/runs/{runId}', {
          params: { path: { workspaceId: active.id, runId: open ?? '' } },
        }),
      ).data,
  })
  if (runs.isPending) return <LoadingState />
  if ((runs.data ?? []).length === 0)
    return (
      <EmptyState
        icon={WorkflowIcon}
        title={t('automation.noRunsTitle')}
        body={t('automation.noRunsBody')}
      />
    )

  return (
    <>
      <ul className="flex flex-col divide-y divide-border rounded-card border border-border bg-surface">
        {runs.data?.map((r) => (
          <li key={r.id}>
            <button
              type="button"
              onClick={() => setOpen(r.id)}
              className="flex w-full flex-wrap items-center justify-between gap-2 px-4 py-3 text-start text-sm hover:bg-surface-muted"
            >
              <span className="min-w-0">
                <span className="font-medium">{r.workflow.name}</span>
                <span className="block truncate text-xs text-fg-muted">
                  {new Date(r.created_at).toLocaleString(i18n.language, {
                    dateStyle: 'short',
                    timeStyle: 'short',
                  })}{' '}
                  · {r.summary ?? ''}
                </span>
              </span>
              {r.dry_run ? (
                <StatusBadge tone="info">{t('automation.dryRunBadge')}</StatusBadge>
              ) : (
                <RunStatus status={r.status} />
              )}
            </button>
          </li>
        ))}
      </ul>
      <Dialog
        open={open !== null}
        onOpenChange={(o) => !o && setOpen(null)}
        title={t('automation.runTitle')}
        className="w-[min(40rem,calc(100vw-2rem))]"
      >
        {detail.data ? <RunView run={detail.data} /> : <LoadingState />}
      </Dialog>
    </>
  )
}

function RecipeLibrary() {
  const { t } = useTranslation()
  const { active, can } = useWorkspace()
  const catalog = useCatalog(active.id)
  const navigate = useNavigate()
  const action = useAutomationAction(active.id)
  const manage = can('automation.manage')

  return (
    <div className="grid gap-3 sm:grid-cols-2">
      <FormAlert error={action.error} />
      {catalog.data?.recipes.map((r) => (
        <section
          key={r.key}
          aria-labelledby={`recipe-${r.key}`}
          className="flex flex-col gap-2 rounded-card border border-border bg-surface p-4"
        >
          <h2 id={`recipe-${r.key}`} className="font-medium">
            {r.name}
          </h2>
          <p className="flex-1 text-sm text-fg-muted">{r.description}</p>
          <div>
            <Button
              size="sm"
              unavailableReason={manage ? undefined : t('automation.noPermission')}
              loading={action.isPending}
              onClick={() =>
                action.mutate(
                  async () =>
                    unwrap(
                      await api.POST('/workspaces/{workspaceId}/automation/workflows', {
                        params: { path: { workspaceId: active.id } },
                        body: { name: r.name, recipe: r.key },
                      }),
                    ).data,
                  {
                    onSuccess: (wf) => void navigate(`/automation/${(wf as Workflow).id}`),
                  },
                )
              }
            >
              {t('automation.useRecipe')}
            </Button>
          </div>
        </section>
      ))}
    </div>
  )
}
