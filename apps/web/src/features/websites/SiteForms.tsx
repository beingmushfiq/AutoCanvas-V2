import { Download, Plus, X } from 'lucide-react'
import { useState, type FormEvent } from 'react'
import { useTranslation } from 'react-i18next'
import { LoadingState } from '../../components/states/LoadingState.tsx'
import { Button } from '../../components/ui/Button.tsx'
import { Card } from '../../components/ui/Card.tsx'
import { Dialog } from '../../components/ui/Dialog.tsx'
import { FormAlert } from '../../components/ui/FormAlert.tsx'
import { IconButton } from '../../components/ui/IconButton.tsx'
import { NativeSelect } from '../../components/ui/NativeSelect.tsx'
import { StatusBadge } from '../../components/ui/StatusBadge.tsx'
import { TextArea } from '../../components/ui/TextArea.tsx'
import { TextField } from '../../components/ui/TextField.tsx'
import { api, ApiError, unwrap } from '../../lib/api.ts'
import { useWorkspace } from '../workspaces/workspaceStore.ts'
import {
  useSiteAction,
  useSubmissions,
  type FormField,
  type SiteDetail,
  type SiteForm,
} from './webApi.ts'

const FIELD_TYPES = ['text', 'email', 'tel', 'textarea', 'select', 'checkbox'] as const

/** Forms placed on pages, and (for publishers) the submissions they collect. */
export function SiteForms({ site }: { site: SiteDetail }) {
  const { t } = useTranslation()
  const { can } = useWorkspace()
  const [editing, setEditing] = useState<SiteForm | 'new' | null>(null)
  const [inbox, setInbox] = useState<SiteForm | null>(null)

  return (
    <div className="flex flex-col gap-4">
      <p className="text-sm text-fg-muted">{t('site.forms.note')}</p>
      {can('website.edit') && (
        <div>
          <Button
            variant="primary"
            icon={<Plus aria-hidden className="size-4" />}
            onClick={() => setEditing('new')}
          >
            {t('site.forms.new')}
          </Button>
        </div>
      )}
      {site.forms.length === 0 ? (
        <p className="text-sm text-fg-muted">{t('site.forms.none')}</p>
      ) : (
        <ul className="grid gap-3 md:grid-cols-2">
          {site.forms.map((f) => (
            <li key={f.id}>
              <section
                aria-labelledby={`form-${f.id}`}
                className="flex h-full flex-col gap-2 rounded-card border border-border bg-surface p-4"
              >
                <div className="flex items-start justify-between gap-2">
                  <h2 id={`form-${f.id}`} className="font-medium">
                    {f.name}
                  </h2>
                  <StatusBadge tone={f.status === 'active' ? 'success' : 'info'}>
                    {t(`site.forms.status.${f.status}`)}
                  </StatusBadge>
                </div>
                <p className="text-xs text-fg-muted">
                  {f.fields.map((x) => x.label).join(', ')}
                  {f.consent_text ? ` · ${t('site.forms.withConsent')}` : ''}
                </p>
                <p className="text-sm">
                  {t('site.forms.counts', { total: f.submissions.total, new: f.submissions.new })}
                </p>
                <div className="flex gap-2">
                  {can('website.publish') && (
                    <Button size="sm" variant="primary" onClick={() => setInbox(f)}>
                      {t('site.forms.open')}
                    </Button>
                  )}
                  {can('website.edit') && (
                    <Button size="sm" variant="ghost" onClick={() => setEditing(f)}>
                      {t('site.forms.edit')}
                    </Button>
                  )}
                </div>
              </section>
            </li>
          ))}
        </ul>
      )}
      {editing !== null && (
        <FormDialog
          site={site}
          form={editing === 'new' ? null : editing}
          onClose={() => setEditing(null)}
        />
      )}
      {inbox && <Inbox site={site} form={inbox} onClose={() => setInbox(null)} />}
    </div>
  )
}

function FormDialog({
  site,
  form,
  onClose,
}: {
  site: SiteDetail
  form: SiteForm | null
  onClose: () => void
}) {
  const { t } = useTranslation()
  const { active } = useWorkspace()
  const action = useSiteAction(active.id)
  const [name, setName] = useState(form?.name ?? '')
  const [fields, setFields] = useState<FormField[]>(
    form?.fields ?? [
      { key: 'name', label: 'Your name', type: 'text', required: true },
      { key: 'email', label: 'Email', type: 'email', required: true },
      { key: 'message', label: 'Message', type: 'textarea', required: false },
    ],
  )
  const [consent, setConsent] = useState(form?.consent_text ?? '')
  const [success, setSuccess] = useState(form?.success_message ?? '')
  const [status, setStatus] = useState(form?.status ?? 'active')
  const errors = action.error instanceof ApiError ? action.error.fieldErrors : {}
  const set = (i: number, patch: Partial<FormField>) =>
    setFields(fields.map((f, j) => (j === i ? { ...f, ...patch } : f)))
  const submit = (e: FormEvent) => {
    e.preventDefault()
    const body = {
      name,
      fields,
      consent_text: consent || null,
      success_message: success || null,
      status,
    }
    action.mutate(
      async () =>
        form
          ? unwrap(
              await api.PATCH('/workspaces/{workspaceId}/websites/{projectId}/forms/{formId}', {
                params: { path: { workspaceId: active.id, projectId: site.id, formId: form.id } },
                body,
              }),
            )
          : unwrap(
              await api.POST('/workspaces/{workspaceId}/websites/{projectId}/forms', {
                params: { path: { workspaceId: active.id, projectId: site.id } },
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
      title={form ? t('site.forms.editTitle', { name: form.name }) : t('site.forms.new')}
      className="w-[min(44rem,calc(100vw-2rem))]"
    >
      <form noValidate onSubmit={submit} className="flex flex-col gap-3">
        <TextField
          label={t('site.forms.name')}
          value={name}
          maxLength={120}
          onChange={(e) => setName(e.target.value)}
          error={errors.name?.[0]}
        />
        <ol className="flex flex-col gap-2">
          {fields.map((f, i) => (
            <li
              key={i}
              className="grid items-end gap-2 sm:grid-cols-[8rem_minmax(0,1fr)_8rem_auto_auto]"
            >
              <TextField
                label={t('site.forms.key', { number: i + 1 })}
                value={f.key}
                onChange={(e) => set(i, { key: e.target.value })}
                error={errors[`fields.${i}.key`]?.[0]}
              />
              <TextField
                label={t('site.forms.label')}
                value={f.label}
                onChange={(e) => set(i, { label: e.target.value })}
                error={errors[`fields.${i}.label`]?.[0]}
              />
              <NativeSelect
                label={t('site.forms.type')}
                value={f.type}
                onChange={(e) => set(i, { type: e.target.value as FormField['type'] })}
                options={FIELD_TYPES.map((k) => ({ value: k, label: t(`site.forms.types.${k}`) }))}
              />
              <label className="flex h-10 items-center gap-1 text-sm">
                <input
                  type="checkbox"
                  checked={f.required}
                  onChange={(e) => set(i, { required: e.target.checked })}
                />
                {t('site.forms.required')}
              </label>
              <IconButton
                label={t('site.forms.removeField', { number: i + 1 })}
                icon={<X aria-hidden className="size-4" />}
                disabled={fields.length === 1}
                onClick={() => setFields(fields.filter((_, j) => j !== i))}
              />
              {f.type === 'select' && (
                <div className="sm:col-span-5">
                  <TextField
                    label={t('site.forms.options')}
                    hint={t('site.commaHint')}
                    value={(f.options ?? []).join(', ')}
                    onChange={(e) =>
                      set(i, { options: e.target.value.split(',').map((o) => o.trim()) })
                    }
                    error={errors[`fields.${i}.options`]?.[0]}
                  />
                </div>
              )}
            </li>
          ))}
        </ol>
        {errors.fields && <p className="text-sm text-danger">{errors.fields[0]}</p>}
        <div>
          <Button
            size="sm"
            variant="ghost"
            icon={<Plus aria-hidden className="size-4" />}
            onClick={() =>
              setFields([...fields, { key: '', label: '', type: 'text', required: false }])
            }
          >
            {t('site.forms.addField')}
          </Button>
        </div>
        <TextArea
          label={t('site.forms.consent')}
          hint={t('site.forms.consentHint')}
          rows={2}
          maxLength={600}
          value={consent}
          onChange={(e) => setConsent(e.target.value)}
        />
        <TextField
          label={t('site.forms.success')}
          value={success}
          maxLength={300}
          onChange={(e) => setSuccess(e.target.value)}
        />
        {form && (
          <NativeSelect
            label={t('site.forms.state')}
            value={status}
            onChange={(e) => setStatus(e.target.value as 'active')}
            options={[
              { value: 'active', label: t('site.forms.status.active') },
              { value: 'closed', label: t('site.forms.status.closed') },
            ]}
          />
        )}
        {Object.keys(errors).length === 0 && <FormAlert error={action.error} />}
        <div className="flex justify-end gap-2">
          <Button variant="ghost" onClick={onClose}>
            {t('common.cancel')}
          </Button>
          <Button type="submit" variant="primary" loading={action.isPending}>
            {t('site.forms.save')}
          </Button>
        </div>
      </form>
    </Dialog>
  )
}

function Inbox({ site, form, onClose }: { site: SiteDetail; form: SiteForm; onClose: () => void }) {
  const { t, i18n } = useTranslation()
  const { active } = useWorkspace()
  const [status, setStatus] = useState('')
  const rows = useSubmissions(active.id, site.id, form.id, status)
  const action = useSiteAction(active.id)
  const base = { workspaceId: active.id, projectId: site.id }
  const mark = (id: string, next: 'read' | 'spam' | 'archived') =>
    action.mutate(async () =>
      unwrap(
        await api.PATCH(
          '/workspaces/{workspaceId}/websites/{projectId}/submissions/{submissionId}',
          { params: { path: { ...base, submissionId: id } }, body: { status: next } },
        ),
      ),
    )
  return (
    <Dialog
      open
      onOpenChange={(o) => !o && onClose()}
      title={t('site.forms.inboxTitle', { name: form.name })}
      description={t('site.forms.inboxNote')}
      className="w-[min(48rem,calc(100vw-2rem))]"
    >
      <div className="flex flex-col gap-3">
        <div className="flex flex-wrap items-end justify-between gap-2">
          <div className="w-48">
            <NativeSelect
              label={t('site.forms.show')}
              value={status}
              onChange={(e) => setStatus(e.target.value)}
              options={[
                { value: '', label: t('site.forms.filters.inbox') },
                ...(['new', 'read', 'spam', 'archived'] as const).map((k) => ({
                  value: k,
                  label: t(`site.forms.filters.${k}`),
                })),
              ]}
            />
          </div>
          <a
            className="inline-flex items-center gap-1 text-sm text-accent hover:underline"
            href={`/api/v1/workspaces/${active.id}/websites/${site.id}/forms/${form.id}/submissions/export`}
            download
          >
            <Download aria-hidden className="size-4" />
            {t('site.forms.export')}
          </a>
        </div>
        {rows.isPending ? (
          <LoadingState />
        ) : (rows.data ?? []).length === 0 ? (
          <p className="text-sm text-fg-muted">{t('site.forms.noSubmissions')}</p>
        ) : (
          <ul className="flex max-h-[28rem] flex-col gap-2 overflow-y-auto">
            {rows.data?.map((r) => (
              <li key={r.id}>
                <Card>
                  <dl className="grid grid-cols-[8rem_minmax(0,1fr)] gap-x-3 gap-y-1 text-sm">
                    {form.fields.map((f) => (
                      <div key={f.key} className="contents">
                        <dt className="text-fg-muted">{f.label}</dt>
                        <dd className="break-words whitespace-pre-wrap">{r.data[f.key] || '—'}</dd>
                      </div>
                    ))}
                  </dl>
                  <p className="mt-2 text-xs text-fg-muted">
                    {new Date(r.created_at).toLocaleString(i18n.language, {
                      dateStyle: 'medium',
                      timeStyle: 'short',
                    })}
                    {' · '}
                    {r.consent_given ? t('site.forms.consented') : t('site.forms.noConsent')}
                    {' · '}
                    {t(`site.forms.filters.${r.status}`)}
                  </p>
                  <div className="mt-2 flex flex-wrap gap-1">
                    {r.status === 'new' && (
                      <Button size="sm" variant="ghost" onClick={() => mark(r.id, 'read')}>
                        {t('site.forms.markRead')}
                      </Button>
                    )}
                    {r.status !== 'spam' && (
                      <Button size="sm" variant="ghost" onClick={() => mark(r.id, 'spam')}>
                        {t('site.forms.markSpam')}
                      </Button>
                    )}
                    {r.status !== 'archived' && (
                      <Button size="sm" variant="ghost" onClick={() => mark(r.id, 'archived')}>
                        {t('site.forms.archive')}
                      </Button>
                    )}
                    <Button
                      size="sm"
                      variant="ghost"
                      onClick={() =>
                        action.mutate(async () =>
                          unwrap(
                            await api.DELETE(
                              '/workspaces/{workspaceId}/websites/{projectId}/submissions/{submissionId}',
                              { params: { path: { ...base, submissionId: r.id } } },
                            ),
                          ),
                        )
                      }
                    >
                      {t('site.forms.delete')}
                    </Button>
                  </div>
                </Card>
              </li>
            ))}
          </ul>
        )}
        <FormAlert error={action.error} />
      </div>
    </Dialog>
  )
}
