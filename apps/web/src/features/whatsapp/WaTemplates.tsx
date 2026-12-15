import { FileText } from 'lucide-react'
import { useState, type FormEvent } from 'react'
import { useTranslation } from 'react-i18next'
import { EmptyState } from '../../components/states/EmptyState.tsx'
import { LoadingState } from '../../components/states/LoadingState.tsx'
import { Button } from '../../components/ui/Button.tsx'
import { Dialog } from '../../components/ui/Dialog.tsx'
import { FormAlert } from '../../components/ui/FormAlert.tsx'
import { NativeSelect } from '../../components/ui/NativeSelect.tsx'
import { StatusBadge } from '../../components/ui/StatusBadge.tsx'
import { TextArea } from '../../components/ui/TextArea.tsx'
import { TextField } from '../../components/ui/TextField.tsx'
import { api, ApiError, unwrap } from '../../lib/api.ts'
import { useWorkspace } from '../workspaces/workspaceStore.ts'
import {
  renderTemplate,
  templateTone,
  useWaAction,
  useWaTemplates,
  type WaNumber,
  type WaTemplate,
} from './waApi.ts'

/** Template manager: category, language, variables with examples, review status and versions. */
export function WaTemplates({ numbers }: { numbers: WaNumber[] }) {
  const { t } = useTranslation()
  const { active } = useWorkspace()
  const templates = useWaTemplates(active.id)
  const action = useWaAction(active.id)
  const [editing, setEditing] = useState<WaTemplate | 'new' | null>(null)
  if (numbers.length === 0) return null

  return (
    <div className="flex flex-col gap-4">
      <div>
        <Button variant="primary" onClick={() => setEditing('new')}>
          {t('wa.templates.new')}
        </Button>
      </div>
      <p className="text-sm text-fg-muted">{t('wa.templates.note')}</p>
      <FormAlert error={action.error} />
      {templates.isPending ? (
        <LoadingState />
      ) : (templates.data ?? []).length === 0 ? (
        <EmptyState
          icon={FileText}
          title={t('wa.templates.emptyTitle')}
          body={t('wa.templates.emptyBody')}
        />
      ) : (
        <ul className="grid gap-3 md:grid-cols-2">
          {templates.data?.map((tpl) => (
            <li key={tpl.id}>
              <section
                aria-labelledby={`tpl-${tpl.id}`}
                className="flex h-full flex-col gap-2 rounded-card border border-border bg-surface p-4"
              >
                <div className="flex items-start justify-between gap-2">
                  <h2 id={`tpl-${tpl.id}`} className="font-mono text-sm font-medium">
                    {tpl.name}
                  </h2>
                  <StatusBadge tone={templateTone[tpl.status]}>
                    {t(`wa.templateStatus.${tpl.status}`)}
                  </StatusBadge>
                </div>
                <p className="text-xs text-fg-muted">
                  {t(`wa.categories.${tpl.category}`)} · {tpl.language} ·{' '}
                  {t('wa.templates.version', { number: tpl.version })}
                </p>
                <p className="flex-1 rounded-control bg-surface-muted p-2 text-sm whitespace-pre-wrap">
                  {renderTemplate(tpl.body, tpl.example)}
                </p>
                {tpl.rejection_reason && (
                  <p className="text-xs text-danger">
                    {t('wa.templates.rejected', { reason: tpl.rejection_reason })}
                  </p>
                )}
                <div className="flex gap-2">
                  {['draft', 'rejected'].includes(tpl.status) && (
                    <Button
                      size="sm"
                      variant="primary"
                      loading={action.isPending}
                      onClick={() =>
                        action.mutate(async () =>
                          unwrap(
                            await api.POST(
                              '/workspaces/{workspaceId}/whatsapp/templates/{templateId}/submit',
                              { params: { path: { workspaceId: active.id, templateId: tpl.id } } },
                            ),
                          ),
                        )
                      }
                    >
                      {t('wa.templates.submit')}
                    </Button>
                  )}
                  {tpl.status !== 'pending' && (
                    <Button size="sm" variant="ghost" onClick={() => setEditing(tpl)}>
                      {t('wa.edit')}
                    </Button>
                  )}
                </div>
              </section>
            </li>
          ))}
        </ul>
      )}
      {editing !== null && (
        <TemplateDialog
          template={editing === 'new' ? null : editing}
          numbers={numbers}
          onClose={() => setEditing(null)}
        />
      )}
    </div>
  )
}

function TemplateDialog({
  template,
  numbers,
  onClose,
}: {
  template: WaTemplate | null
  numbers: WaNumber[]
  onClose: () => void
}) {
  const { t } = useTranslation()
  const { active } = useWorkspace()
  const action = useWaAction(active.id)
  const accounts = [...new Map(numbers.map((n) => [n.account.id, n.account])).values()]
  const [f, setF] = useState({
    account_id: template?.account_id ?? accounts[0]?.id ?? '',
    name: template?.name ?? '',
    language: template?.language ?? 'en',
    category: template?.category ?? 'utility',
    body: template?.body ?? '',
    example: template?.example ?? [],
  })
  const vars = Math.max(0, ...[...f.body.matchAll(/\{\{(\d+)\}\}/g)].map((m) => Number(m[1])))
  const errors = action.error instanceof ApiError ? action.error.fieldErrors : {}
  const submit = (e: FormEvent) => {
    e.preventDefault()
    const body = { ...f, category: f.category as 'utility', example: f.example.slice(0, vars) }
    action.mutate(
      async () =>
        template
          ? unwrap(
              await api.PATCH('/workspaces/{workspaceId}/whatsapp/templates/{templateId}', {
                params: { path: { workspaceId: active.id, templateId: template.id } },
                body: {
                  language: body.language,
                  category: body.category,
                  body: body.body,
                  example: body.example,
                },
              }),
            )
          : unwrap(
              await api.POST('/workspaces/{workspaceId}/whatsapp/templates', {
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
      title={
        template ? t('wa.templates.editTitle', { name: template.name }) : t('wa.templates.new')
      }
      description={template?.status === 'approved' ? t('wa.templates.editApproved') : undefined}
      className="w-[min(36rem,calc(100vw-2rem))]"
    >
      <form noValidate onSubmit={submit} className="flex flex-col gap-3">
        {!template && accounts.length > 1 && (
          <NativeSelect
            label={t('wa.templates.account')}
            value={f.account_id}
            onChange={(e) => setF({ ...f, account_id: e.target.value })}
            options={accounts.map((a) => ({ value: a.id, label: a.name }))}
          />
        )}
        <div className="grid gap-3 sm:grid-cols-3">
          <TextField
            label={t('wa.templates.name')}
            hint={t('wa.templates.nameHint')}
            value={f.name}
            disabled={template !== null}
            onChange={(e) => setF({ ...f, name: e.target.value })}
            error={errors.name?.[0]}
          />
          <TextField
            label={t('wa.templates.language')}
            value={f.language}
            onChange={(e) => setF({ ...f, language: e.target.value })}
          />
          <NativeSelect
            label={t('wa.templates.category')}
            value={f.category}
            onChange={(e) => setF({ ...f, category: e.target.value as 'utility' })}
            options={(['marketing', 'utility', 'authentication'] as const).map((c) => ({
              value: c,
              label: t(`wa.categories.${c}`),
            }))}
          />
        </div>
        <p className="text-xs text-fg-muted">{t('wa.templates.categoryNote')}</p>
        <TextArea
          label={t('wa.templates.body')}
          hint={t('wa.templates.bodyHint')}
          rows={4}
          maxLength={1024}
          value={f.body}
          onChange={(e) => setF({ ...f, body: e.target.value })}
          error={errors.body?.[0]}
        />
        {Array.from({ length: vars }, (_, i) => (
          <TextField
            key={i}
            label={t('wa.templates.example', { number: i + 1 })}
            value={f.example[i] ?? ''}
            onChange={(e) =>
              setF({ ...f, example: Object.assign([...f.example], { [i]: e.target.value }) })
            }
          />
        ))}
        {errors.example && <p className="text-xs text-danger">{errors.example[0]}</p>}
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
