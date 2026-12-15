import { Plus, Route, X } from 'lucide-react'
import { useState, type FormEvent } from 'react'
import { useTranslation } from 'react-i18next'
import { EmptyState } from '../../components/states/EmptyState.tsx'
import { LoadingState } from '../../components/states/LoadingState.tsx'
import { Button } from '../../components/ui/Button.tsx'
import { Dialog } from '../../components/ui/Dialog.tsx'
import { FormAlert } from '../../components/ui/FormAlert.tsx'
import { IconButton } from '../../components/ui/IconButton.tsx'
import { NativeSelect } from '../../components/ui/NativeSelect.tsx'
import { StatusBadge } from '../../components/ui/StatusBadge.tsx'
import { TextField } from '../../components/ui/TextField.tsx'
import { api, ApiError, unwrap } from '../../lib/api.ts'
import { useWorkspace } from '../workspaces/workspaceStore.ts'
import { useWaAction, useWaFlows, type WaFlow, type WaFlowStep, type WaNumber } from './waApi.ts'

/** Keyword flows: messages, questions and hand-off to a person; they say they're automated. */
export function WaFlows({ numbers }: { numbers: WaNumber[] }) {
  const { t } = useTranslation()
  const { active } = useWorkspace()
  const flows = useWaFlows(active.id)
  const action = useWaAction(active.id)
  const [editing, setEditing] = useState<WaFlow | 'new' | null>(null)
  if (numbers.length === 0) return null

  return (
    <div className="flex flex-col gap-4">
      <div>
        <Button variant="primary" onClick={() => setEditing('new')}>
          {t('wa.flows.new')}
        </Button>
      </div>
      <p className="text-sm text-fg-muted">{t('wa.flows.note')}</p>
      <FormAlert error={action.error} />
      {flows.isPending ? (
        <LoadingState />
      ) : (flows.data ?? []).length === 0 ? (
        <EmptyState icon={Route} title={t('wa.flows.emptyTitle')} body={t('wa.flows.emptyBody')} />
      ) : (
        <ul className="grid gap-3 md:grid-cols-2">
          {flows.data?.map((flow) => (
            <li key={flow.id}>
              <section
                aria-labelledby={`flow-${flow.id}`}
                className="flex h-full flex-col gap-2 rounded-card border border-border bg-surface p-4"
              >
                <div className="flex items-start justify-between gap-2">
                  <h2 id={`flow-${flow.id}`} className="font-medium">
                    {flow.name}
                  </h2>
                  <StatusBadge tone={flow.status === 'active' ? 'success' : 'info'}>
                    {t(`wa.flowStatus.${flow.status}`)}
                  </StatusBadge>
                </div>
                <p className="text-xs text-fg-muted">
                  {t('wa.flows.when', { keywords: flow.keywords.join(', ') })}
                </p>
                <ol className="flex-1 list-decimal ps-5 text-sm">
                  {flow.steps.map((s, i) => (
                    <li key={i}>
                      <span className="text-fg-muted">{t(`wa.flows.types.${s.type}`)}:</span>{' '}
                      {s.text || '—'}
                    </li>
                  ))}
                </ol>
                <p className="text-xs text-fg-muted">
                  {t('wa.flows.runs', { total: flow.runs.total, handed: flow.runs.handed_off })}
                </p>
                <div className="flex gap-2">
                  <Button
                    size="sm"
                    variant={flow.status === 'active' ? 'secondary' : 'primary'}
                    onClick={() =>
                      action.mutate(async () =>
                        unwrap(
                          await api.POST(
                            '/workspaces/{workspaceId}/whatsapp/flows/{flowId}/status',
                            {
                              params: { path: { workspaceId: active.id, flowId: flow.id } },
                              body: { status: flow.status === 'active' ? 'paused' : 'active' },
                            },
                          ),
                        ),
                      )
                    }
                  >
                    {flow.status === 'active' ? t('wa.flows.pause') : t('wa.flows.activate')}
                  </Button>
                  <Button size="sm" variant="ghost" onClick={() => setEditing(flow)}>
                    {t('wa.edit')}
                  </Button>
                </div>
              </section>
            </li>
          ))}
        </ul>
      )}
      {editing !== null && (
        <FlowDialog
          flow={editing === 'new' ? null : editing}
          numbers={numbers}
          onClose={() => setEditing(null)}
        />
      )}
    </div>
  )
}

function FlowDialog({
  flow,
  numbers,
  onClose,
}: {
  flow: WaFlow | null
  numbers: WaNumber[]
  onClose: () => void
}) {
  const { t } = useTranslation()
  const { active } = useWorkspace()
  const action = useWaAction(active.id)
  const [name, setName] = useState(flow?.name ?? '')
  const [number, setNumber] = useState(flow?.phone_number_id ?? numbers[0]?.id ?? '')
  const [keywords, setKeywords] = useState(flow?.keywords.join(', ') ?? '')
  const [steps, setSteps] = useState<WaFlowStep[]>(
    flow?.steps ?? [
      { type: 'message', text: '' },
      { type: 'handoff', text: '' },
    ],
  )
  const errors = action.error instanceof ApiError ? action.error.fieldErrors : {}
  const set = (i: number, patch: Partial<WaFlowStep>) =>
    setSteps(steps.map((s, j) => (j === i ? { ...s, ...patch } : s)))
  const submit = (e: FormEvent) => {
    e.preventDefault()
    const body = {
      name,
      phone_number_id: number,
      keywords: keywords
        .split(',')
        .map((k) => k.trim())
        .filter(Boolean),
      steps,
    }
    action.mutate(
      async () =>
        flow
          ? unwrap(
              await api.PATCH('/workspaces/{workspaceId}/whatsapp/flows/{flowId}', {
                params: { path: { workspaceId: active.id, flowId: flow.id } },
                body,
              }),
            )
          : unwrap(
              await api.POST('/workspaces/{workspaceId}/whatsapp/flows', {
                params: { path: { workspaceId: active.id } },
                body,
              }),
            ),
      { onSuccess: onClose },
    )
  }

  return (
    <Dialog
      open
      onOpenChange={(o) => !o && onClose()}
      title={flow ? t('wa.flows.editTitle', { name: flow.name }) : t('wa.flows.new')}
      description={flow?.status === 'active' ? t('wa.flows.editActive') : undefined}
      className="w-[min(40rem,calc(100vw-2rem))]"
    >
      <form noValidate onSubmit={submit} className="flex flex-col gap-3">
        <div className="grid gap-3 sm:grid-cols-2">
          <TextField
            label={t('wa.flows.name')}
            value={name}
            maxLength={120}
            onChange={(e) => setName(e.target.value)}
            error={errors.name?.[0]}
          />
          <NativeSelect
            label={t('wa.flows.number')}
            value={number}
            onChange={(e) => setNumber(e.target.value)}
            options={numbers.map((n) => ({ value: n.id, label: n.display_number }))}
          />
        </div>
        <TextField
          label={t('wa.flows.keywords')}
          hint={t('wa.commaHint')}
          value={keywords}
          onChange={(e) => setKeywords(e.target.value)}
          error={errors.keywords?.[0]}
        />
        <ol className="flex flex-col gap-2">
          {steps.map((s, i) => (
            <li
              key={i}
              className="grid items-end gap-2 sm:grid-cols-[9rem_minmax(0,1fr)_8rem_auto]"
            >
              <NativeSelect
                label={t('wa.flows.step', { number: i + 1 })}
                value={s.type}
                onChange={(e) => set(i, { type: e.target.value as 'message' })}
                options={(['message', 'question', 'handoff'] as const).map((k) => ({
                  value: k,
                  label: t(`wa.flows.types.${k}`),
                }))}
              />
              <TextField
                label={t('wa.flows.text')}
                value={s.text}
                onChange={(e) => set(i, { text: e.target.value })}
                error={errors[`steps.${i}`]?.[0]}
              />
              {s.type === 'question' ? (
                <TextField
                  label={t('wa.flows.field')}
                  value={s.field ?? ''}
                  onChange={(e) => set(i, { field: e.target.value })}
                />
              ) : (
                <span />
              )}
              <IconButton
                label={t('wa.flows.remove', { number: i + 1 })}
                icon={<X aria-hidden className="size-4" />}
                disabled={steps.length === 1}
                onClick={() => setSteps(steps.filter((_, j) => j !== i))}
              />
            </li>
          ))}
        </ol>
        <div>
          <Button
            size="sm"
            icon={<Plus aria-hidden className="size-4" />}
            onClick={() => setSteps([...steps, { type: 'message', text: '' }])}
          >
            {t('wa.flows.addStep')}
          </Button>
        </div>
        {Object.keys(errors).length === 0 && <FormAlert error={action.error} />}
        <div className="flex justify-end gap-2">
          <Button variant="ghost" onClick={onClose}>
            {t('common.cancel')}
          </Button>
          <Button type="submit" variant="primary" loading={action.isPending}>
            {t('wa.save')}
          </Button>
        </div>
      </form>
    </Dialog>
  )
}
