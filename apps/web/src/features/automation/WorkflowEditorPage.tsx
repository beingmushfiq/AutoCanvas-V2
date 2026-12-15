import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { ArrowDown, ArrowUp, ChevronLeft, X } from 'lucide-react'
import { useState, type FormEvent } from 'react'
import { useTranslation } from 'react-i18next'
import { Link, useNavigate, useParams } from 'react-router'
import { LoadingState } from '../../components/states/LoadingState.tsx'
import { Button } from '../../components/ui/Button.tsx'
import { Card } from '../../components/ui/Card.tsx'
import { FormAlert } from '../../components/ui/FormAlert.tsx'
import { IconButton } from '../../components/ui/IconButton.tsx'
import { NativeSelect } from '../../components/ui/NativeSelect.tsx'
import { TextArea } from '../../components/ui/TextArea.tsx'
import { TextField } from '../../components/ui/TextField.tsx'
import { api, ApiError, unwrap } from '../../lib/api.ts'
import { useDocumentTitle } from '../../lib/hooks/useDocumentTitle.ts'
import { useAiProviders } from '../ai/aiApi.ts'
import { useActiveBrand } from '../brands/activeBrand.ts'
import { usePeople } from '../inbox/inboxApi.ts'
import { useWorkspace } from '../workspaces/workspaceStore.ts'
import {
  automationKeys,
  useCatalog,
  useWorkspaceAccounts,
  type Definition,
} from './automationApi.ts'

type Action = Definition['actions'][number]
type Config = Record<string, unknown>

const EMPTY: Definition = {
  trigger: { type: 'manual', config: {} },
  conditions: [],
  actions: [{ type: 'notify', config: { user_ids: [], message: '' } }],
  guardrails: {
    daily_cap: 20,
    weekly_cap: 100,
    cooldown_minutes: 60,
    max_credits_per_day: 200,
    quiet_hours: null,
  },
  scope: { account_ids: [] },
  autopilot_allowlist: [],
}

const list = (v: unknown): string[] =>
  Array.isArray(v) ? v.filter((x): x is string => typeof x === 'string') : []
const words = (s: string) =>
  s
    .split(',')
    .map((w) => w.trim())
    .filter(Boolean)

export function WorkflowEditorPage() {
  const { workflowId } = useParams()
  const { active } = useWorkspace()
  const existing = useQuery({
    queryKey: ['workspaces', active.id, 'automation', 'workflow', workflowId],
    enabled: workflowId !== undefined,
    queryFn: async () =>
      unwrap(
        await api.GET('/workspaces/{workspaceId}/automation/workflows/{workflowId}', {
          params: { path: { workspaceId: active.id, workflowId: workflowId ?? '' } },
        }),
      ).data,
  })
  if (workflowId && existing.isPending)
    return (
      <div className="p-8">
        <LoadingState />
      </div>
    )
  return (
    <Editor
      key={existing.data?.id ?? 'new'}
      id={workflowId ?? null}
      initialName={existing.data?.name ?? ''}
      initial={existing.data?.definition ?? EMPTY}
      status={existing.data?.status ?? null}
    />
  )
}

/** List-based workflow editor (AUTOMATION.md §5: a view of validated JSON; the server checks everything). */
function Editor({
  id,
  initialName,
  initial,
  status,
}: {
  id: string | null
  initialName: string
  initial: Definition
  status: string | null
}) {
  const { t } = useTranslation()
  useDocumentTitle(initialName || t('automation.newWorkflow'))
  const navigate = useNavigate()
  const queryClient = useQueryClient()
  const { active } = useWorkspace()
  const catalog = useCatalog(active.id)
  const people = usePeople(active.id)
  const providers = useAiProviders(active.id)
  const accounts = useWorkspaceAccounts(active.id)
  const { brands } = useActiveBrand()
  const [name, setName] = useState(initialName)
  const [def, setDef] = useState<Definition>(initial)
  const set = (patch: Partial<Definition>) => setDef((d) => ({ ...d, ...patch }))
  const g = def.guardrails ?? {}
  const scope = def.scope?.account_ids ?? []
  const allow = def.autopilot_allowlist ?? []
  const external = (catalog.data?.actions ?? []).filter((a) => a.external).map((a) => a.key)

  const save = useMutation({
    mutationFn: async () => {
      const path = { params: { path: { workspaceId: active.id } } }
      return id
        ? unwrap(
            await api.PATCH('/workspaces/{workspaceId}/automation/workflows/{workflowId}', {
              params: { path: { workspaceId: active.id, workflowId: id } },
              body: { name, definition: def },
            }),
          ).data
        : unwrap(
            await api.POST('/workspaces/{workspaceId}/automation/workflows', {
              ...path,
              body: { name, definition: def },
            }),
          ).data
    },
    onSuccess: async () => {
      await queryClient.invalidateQueries({ queryKey: automationKeys.all(active.id) })
      await navigate('/automation')
    },
  })
  const fieldErrors = save.error instanceof ApiError ? Object.entries(save.error.fieldErrors) : []
  const updateAction = (i: number, patch: Partial<Action>) =>
    set({ actions: def.actions.map((a, j) => (j === i ? { ...a, ...patch } : a)) })
  const setConfig = (i: number, key: string, value: unknown) =>
    updateAction(i, { config: { ...(def.actions[i]?.config ?? {}), [key]: value } })
  const move = (i: number, dir: -1 | 1) => {
    const next = [...def.actions]
    const [item] = next.splice(i, 1)
    if (item) next.splice(i + dir, 0, item)
    set({ actions: next })
  }
  const providerOptions = (providers.data ?? []).map((p) => ({
    value: p.key,
    label: p.is_simulated ? t('ai.simulatedOption', { name: p.name }) : p.name,
  }))
  const peoplePicker = (
    i: number,
    cfg: Config,
    filter?: (p: { can_handle_inbox: boolean }) => boolean,
  ) => (
    <fieldset className="flex flex-col gap-1">
      <legend className="mb-1 text-xs font-medium">{t('automation.editor.notifyWho')}</legend>
      {(people.data ?? [])
        .filter((p) => (filter ? filter(p) : true))
        .map((p) => (
          <label key={p.id} className="flex items-center gap-2 text-sm">
            <input
              type="checkbox"
              className="size-4 accent-(--accent)"
              checked={list(cfg.user_ids).includes(p.id)}
              onChange={() =>
                setConfig(
                  i,
                  'user_ids',
                  list(cfg.user_ids).includes(p.id)
                    ? list(cfg.user_ids).filter((x) => x !== p.id)
                    : [...list(cfg.user_ids), p.id],
                )
              }
            />
            {p.name}
          </label>
        ))}
      <p className="text-xs text-fg-muted">{t('automation.editor.notifyDefault')}</p>
    </fieldset>
  )

  const submit = (e: FormEvent) => {
    e.preventDefault()
    save.mutate()
  }

  return (
    <form
      onSubmit={submit}
      className="mx-auto flex w-full max-w-4xl flex-col gap-5 px-4 py-6 md:px-8 md:py-8"
    >
      <Link
        to="/automation"
        className="inline-flex items-center gap-1 text-sm text-fg-muted hover:text-fg"
      >
        <ChevronLeft aria-hidden className="size-4 rtl:-scale-x-100" />
        {t('nav.modules.automation.label')}
      </Link>
      <div className="flex flex-wrap items-end justify-between gap-3">
        <h1 className="text-2xl font-semibold tracking-tight">
          {id ? t('automation.editor.editTitle') : t('automation.newWorkflow')}
        </h1>
        <Button
          type="submit"
          variant="primary"
          loading={save.isPending}
          unavailableReason={name.trim() === '' ? t('automation.editor.nameFirst') : undefined}
        >
          {t('automation.editor.save')}
        </Button>
      </div>
      {status === 'active' && (
        <p className="text-sm text-warning">{t('automation.editor.pausesNote')}</p>
      )}
      <FormAlert error={save.error} />
      {fieldErrors.length > 0 && (
        <ul className="flex list-disc flex-col gap-1 ps-5 text-sm text-danger">
          {fieldErrors.map(([field, messages]) => (
            <li key={field}>{messages.join(' ')}</li>
          ))}
        </ul>
      )}

      <Card title={t('automation.editor.basics')}>
        <TextField
          label={t('automation.editor.name')}
          value={name}
          maxLength={120}
          onChange={(e) => setName(e.target.value)}
        />
      </Card>

      <Card title={t('automation.editor.when')}>
        <div className="flex flex-col gap-3">
          <NativeSelect
            label={t('automation.editor.trigger')}
            value={def.trigger.type}
            onChange={(e) =>
              set({
                trigger: {
                  type: e.target.value as Definition['trigger']['type'],
                  config:
                    e.target.value === 'schedule'
                      ? { time: '09:00', timezone: 'UTC', weekdays: [] }
                      : {},
                },
              })
            }
            options={(catalog.data?.triggers ?? []).map((tr) => ({
              value: tr.key,
              label: tr.label,
            }))}
          />
          <p className="text-xs text-fg-muted">
            {catalog.data?.triggers.find((tr) => tr.key === def.trigger.type)?.description}
          </p>
          {def.trigger.type === 'schedule' && (
            <div className="grid gap-3 sm:grid-cols-2">
              <TextField
                label={t('automation.editor.time')}
                type="time"
                value={String(def.trigger.config?.time ?? '09:00')}
                onChange={(e) =>
                  set({
                    trigger: {
                      ...def.trigger,
                      config: { ...def.trigger.config, time: e.target.value },
                    },
                  })
                }
              />
              <TextField
                label={t('automation.editor.timezone')}
                value={String(def.trigger.config?.timezone ?? 'UTC')}
                onChange={(e) =>
                  set({
                    trigger: {
                      ...def.trigger,
                      config: { ...def.trigger.config, timezone: e.target.value },
                    },
                  })
                }
              />
              <fieldset className="flex flex-wrap gap-3 sm:col-span-2">
                <legend className="mb-1 text-xs font-medium">
                  {t('automation.editor.weekdays')}
                </legend>
                {([1, 2, 3, 4, 5, 6, 7] as const).map((d) => {
                  const days = Array.isArray(def.trigger.config?.weekdays)
                    ? (def.trigger.config.weekdays as number[])
                    : []
                  return (
                    <label key={d} className="flex items-center gap-1 text-sm">
                      <input
                        type="checkbox"
                        className="size-4 accent-(--accent)"
                        checked={days.includes(d)}
                        onChange={() =>
                          set({
                            trigger: {
                              ...def.trigger,
                              config: {
                                ...def.trigger.config,
                                weekdays: days.includes(d)
                                  ? days.filter((x) => x !== d)
                                  : [...days, d],
                              },
                            },
                          })
                        }
                      />
                      {t(`automation.editor.day.${d}`)}
                    </label>
                  )
                })}
              </fieldset>
            </div>
          )}
          {def.trigger.type === 'keyword.detected' && (
            <TextField
              label={t('automation.editor.keywords')}
              hint={t('automation.editor.commaHint')}
              value={list(def.trigger.config?.keywords).join(', ')}
              onChange={(e) =>
                set({ trigger: { ...def.trigger, config: { keywords: words(e.target.value) } } })
              }
            />
          )}
          {(['text_contains', 'text_not_contains'] as const).map((type) => {
            const c = (def.conditions ?? []).find((x) => x.type === type)
            return (
              <TextField
                key={type}
                label={t(`automation.editor.${type}`)}
                hint={t('automation.editor.commaHint')}
                value={list(c?.config?.values).join(', ')}
                onChange={(e) => {
                  const rest = (def.conditions ?? []).filter((x) => x.type !== type)
                  const values = words(e.target.value)
                  set({
                    conditions: values.length ? [...rest, { type, config: { values } }] : rest,
                  })
                }}
              />
            )
          })}
        </div>
      </Card>

      <Card title={t('automation.editor.then')}>
        <ol className="flex flex-col gap-3">
          {def.actions.map((a, i) => {
            const cfg = (a.config ?? {}) as Config
            const meta = catalog.data?.actions.find((x) => x.key === a.type)
            return (
              <li
                key={`${i}-${a.type}`}
                className="flex flex-col gap-3 rounded-control border border-border p-3"
              >
                <div className="flex items-end gap-2">
                  <div className="flex-1">
                    <NativeSelect
                      label={t('automation.editor.step', { number: i + 1 })}
                      value={a.type}
                      onChange={(e) =>
                        updateAction(i, { type: e.target.value as Action['type'], config: {} })
                      }
                      options={(catalog.data?.actions ?? []).map((x) => ({
                        value: x.key,
                        label: x.label,
                      }))}
                    />
                  </div>
                  <IconButton
                    label={t('automation.editor.moveUp', { number: i + 1 })}
                    icon={<ArrowUp aria-hidden className="size-4" />}
                    disabled={i === 0}
                    onClick={() => move(i, -1)}
                  />
                  <IconButton
                    label={t('automation.editor.moveDown', { number: i + 1 })}
                    icon={<ArrowDown aria-hidden className="size-4" />}
                    disabled={i === def.actions.length - 1}
                    onClick={() => move(i, 1)}
                  />
                  <IconButton
                    label={t('automation.editor.remove', { number: i + 1 })}
                    icon={<X aria-hidden className="size-4" />}
                    disabled={def.actions.length === 1}
                    onClick={() => set({ actions: def.actions.filter((_, j) => j !== i) })}
                  />
                </div>
                {meta && <p className="text-xs text-fg-muted">{meta.description}</p>}
                {a.type === 'notify' && (
                  <>
                    {peoplePicker(i, cfg)}
                    <TextField
                      label={t('automation.editor.message')}
                      value={String(cfg.message ?? '')}
                      maxLength={300}
                      onChange={(e) => setConfig(i, 'message', e.target.value)}
                    />
                  </>
                )}
                {a.type === 'create_report' && peoplePicker(i, cfg)}
                {a.type === 'assign_inbox' && (
                  <NativeSelect
                    label={t('automation.editor.assignTo')}
                    value={String(cfg.user_id ?? '')}
                    onChange={(e) => setConfig(i, 'user_id', e.target.value || null)}
                    options={[
                      { value: '', label: t('automation.editor.activator') },
                      ...(people.data ?? [])
                        .filter((p) => p.can_handle_inbox)
                        .map((p) => ({ value: p.id, label: p.name })),
                    ]}
                  />
                )}
                {(a.type === 'draft_reply' || a.type === 'draft_post') && (
                  <NativeSelect
                    label={t('ai.provider')}
                    value={String(cfg.provider ?? 'simulated')}
                    onChange={(e) => setConfig(i, 'provider', e.target.value)}
                    options={providerOptions}
                  />
                )}
                {a.type === 'draft_post' && (
                  <>
                    <NativeSelect
                      label={t('content.brand')}
                      value={String(cfg.brand_id ?? '')}
                      onChange={(e) => setConfig(i, 'brand_id', e.target.value || null)}
                      options={[
                        { value: '', label: t('content.chooseBrand') },
                        ...brands.map((b) => ({ value: b.id, label: b.name })),
                      ]}
                    />
                    <TextArea
                      label={t('ai.instructions')}
                      rows={2}
                      maxLength={1000}
                      value={String(cfg.instructions ?? '')}
                      onChange={(e) => setConfig(i, 'instructions', e.target.value)}
                    />
                  </>
                )}
                {meta?.external && (
                  <label
                    className="flex items-start gap-2 text-sm"
                    aria-label={t('automation.editor.allowAutopilot')}
                  >
                    <input
                      type="checkbox"
                      className="mt-0.5 size-4 accent-(--accent)"
                      checked={allow.includes(a.type)}
                      onChange={() =>
                        set({
                          autopilot_allowlist: allow.includes(a.type)
                            ? allow.filter((x) => x !== a.type)
                            : [...allow, a.type],
                        })
                      }
                    />
                    <span>
                      <span className="font-medium">{t('automation.editor.allowAutopilot')}</span>
                      <span className="block text-xs text-fg-muted">
                        {t('automation.editor.allowAutopilotHint')}
                      </span>
                    </span>
                  </label>
                )}
              </li>
            )
          })}
        </ol>
        <div className="mt-3">
          <Button
            size="sm"
            unavailableReason={
              def.actions.length >= 8 ? t('automation.editor.maxSteps') : undefined
            }
            onClick={() => set({ actions: [...def.actions, { type: 'notify', config: {} }] })}
          >
            {t('automation.editor.addStep')}
          </Button>
        </div>
      </Card>

      <Card title={t('automation.editor.limits')}>
        <div className="flex flex-col gap-4">
          <div className="grid gap-3 sm:grid-cols-2">
            {(['daily_cap', 'weekly_cap', 'cooldown_minutes', 'max_credits_per_day'] as const).map(
              (k) => (
                <TextField
                  key={k}
                  type="number"
                  min={0}
                  label={t(`automation.editor.${k}`)}
                  value={String(g[k] ?? '')}
                  onChange={(e) => set({ guardrails: { ...g, [k]: Number(e.target.value) } })}
                />
              ),
            )}
          </div>
          <label className="flex items-center gap-2 text-sm">
            <input
              type="checkbox"
              className="size-4 accent-(--accent)"
              checked={g.quiet_hours != null}
              onChange={() =>
                set({
                  guardrails: {
                    ...g,
                    quiet_hours: g.quiet_hours
                      ? null
                      : { start: '22:00', end: '07:00', timezone: 'UTC' },
                  },
                })
              }
            />
            {t('automation.editor.quietHours')}
          </label>
          {g.quiet_hours && (
            <div className="grid gap-3 sm:grid-cols-3">
              <TextField
                label={t('automation.editor.from')}
                type="time"
                value={g.quiet_hours.start}
                onChange={(e) =>
                  g.quiet_hours &&
                  set({
                    guardrails: { ...g, quiet_hours: { ...g.quiet_hours, start: e.target.value } },
                  })
                }
              />
              <TextField
                label={t('automation.editor.until')}
                type="time"
                value={g.quiet_hours.end}
                onChange={(e) =>
                  g.quiet_hours &&
                  set({
                    guardrails: { ...g, quiet_hours: { ...g.quiet_hours, end: e.target.value } },
                  })
                }
              />
              <TextField
                label={t('automation.editor.timezone')}
                value={g.quiet_hours.timezone}
                onChange={(e) =>
                  g.quiet_hours &&
                  set({
                    guardrails: {
                      ...g,
                      quiet_hours: { ...g.quiet_hours, timezone: e.target.value },
                    },
                  })
                }
              />
            </div>
          )}
          {def.actions.some((a) => external.includes(a.type)) && (
            <fieldset className="flex flex-col gap-1">
              <legend className="mb-1 text-sm font-medium">{t('automation.editor.scope')}</legend>
              <p className="mb-1 text-xs text-fg-muted">{t('automation.editor.scopeHint')}</p>
              {accounts.data?.map((a) => (
                <label key={a.id} className="flex items-center gap-2 text-sm">
                  <input
                    type="checkbox"
                    className="size-4 accent-(--accent)"
                    checked={scope.includes(a.id)}
                    onChange={() =>
                      set({
                        scope: {
                          account_ids: scope.includes(a.id)
                            ? scope.filter((x) => x !== a.id)
                            : [...scope, a.id],
                        },
                      })
                    }
                  />
                  {a.display_name}
                </label>
              ))}
            </fieldset>
          )}
        </div>
      </Card>
    </form>
  )
}
