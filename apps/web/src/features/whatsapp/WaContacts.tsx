import { UserPlus } from 'lucide-react'
import { useState, type FormEvent } from 'react'
import { useTranslation } from 'react-i18next'
import { EmptyState } from '../../components/states/EmptyState.tsx'
import { LoadingState } from '../../components/states/LoadingState.tsx'
import { Button } from '../../components/ui/Button.tsx'
import { Dialog } from '../../components/ui/Dialog.tsx'
import { FormAlert } from '../../components/ui/FormAlert.tsx'
import { NativeSelect } from '../../components/ui/NativeSelect.tsx'
import { TextField } from '../../components/ui/TextField.tsx'
import { api, ApiError, unwrap } from '../../lib/api.ts'
import { useWorkspace } from '../workspaces/workspaceStore.ts'
import { useWaAction, useWaContact, useWaContacts } from './waApi.ts'

const PURPOSES = ['marketing', 'utility', 'authentication'] as const
const METHODS = ['web_form', 'in_person', 'paper', 'imported'] as const

/** Contacts with consent by purpose (WHATSAPP_AUTOMATION.md §3): consent is recorded with evidence, never assumed. */
export function WaContacts() {
  const { t } = useTranslation()
  const { active } = useWorkspace()
  const [q, setQ] = useState('')
  const contacts = useWaContacts(active.id, q)
  const [open, setOpen] = useState<string | 'new' | null>(null)

  return (
    <div className="flex flex-col gap-4">
      <div className="flex flex-wrap items-end gap-3">
        <div className="w-64">
          <TextField
            label={t('wa.contacts.search')}
            type="search"
            value={q}
            onChange={(e) => setQ(e.target.value)}
          />
        </div>
        <Button
          variant="primary"
          icon={<UserPlus aria-hidden className="size-4" />}
          onClick={() => setOpen('new')}
        >
          {t('wa.contacts.add')}
        </Button>
      </div>
      <p className="text-sm text-fg-muted">{t('wa.contacts.note')}</p>
      {contacts.isPending ? (
        <LoadingState />
      ) : (contacts.data ?? []).length === 0 ? (
        <EmptyState
          icon={UserPlus}
          title={t('wa.contacts.emptyTitle')}
          body={t('wa.contacts.emptyBody')}
        />
      ) : (
        <div className="overflow-x-auto rounded-card border border-border bg-surface">
          <table className="w-full text-sm">
            <caption className="sr-only">{t('wa.tabs.contacts')}</caption>
            <thead className="text-xs text-fg-muted">
              <tr className="border-b border-border">
                <th scope="col" className="px-4 py-2 text-start font-medium">
                  {t('wa.contacts.name')}
                </th>
                {PURPOSES.map((p) => (
                  <th key={p} scope="col" className="px-4 py-2 text-start font-medium">
                    {t(`wa.purposes.${p}`)}
                  </th>
                ))}
                <th scope="col" className="px-4 py-2">
                  <span className="sr-only">{t('wa.contacts.open')}</span>
                </th>
              </tr>
            </thead>
            <tbody>
              {contacts.data?.map((c) => (
                <tr key={c.id} className="border-b border-border last:border-0">
                  <td className="px-4 py-2">
                    <span className="font-medium">{c.name ?? `+${c.wa_id}`}</span>
                    <span className="block text-xs text-fg-muted">
                      +{c.wa_id}
                      {c.tags.length ? ` · ${c.tags.join(', ')}` : ''}
                      {c.suppressed ? ` · ${t('wa.suppressed')}` : ''}
                    </span>
                  </td>
                  {PURPOSES.map((p) => (
                    <td key={p} className="px-4 py-2">
                      {c.consent[p] === 'granted'
                        ? t('wa.contacts.granted')
                        : c.consent[p] === 'withdrawn'
                          ? t('wa.contacts.withdrawn')
                          : t('wa.contacts.none')}
                    </td>
                  ))}
                  <td className="px-4 py-2 text-end">
                    <Button size="sm" variant="ghost" onClick={() => setOpen(c.id)}>
                      {t('wa.contacts.open')}
                    </Button>
                  </td>
                </tr>
              ))}
            </tbody>
          </table>
        </div>
      )}
      {open === 'new' && (
        <NewContact onClose={() => setOpen(null)} onCreated={(id) => setOpen(id)} />
      )}
      {open !== null && open !== 'new' && <ContactDialog id={open} onClose={() => setOpen(null)} />}
    </div>
  )
}

function NewContact({
  onClose,
  onCreated,
}: {
  onClose: () => void
  onCreated: (id: string) => void
}) {
  const { t } = useTranslation()
  const { active } = useWorkspace()
  const action = useWaAction(active.id)
  const [f, setF] = useState({ wa_id: '', name: '', tags: '' })
  const errors = action.error instanceof ApiError ? action.error.fieldErrors : {}
  const submit = (e: FormEvent) => {
    e.preventDefault()
    action.mutate(
      async () =>
        unwrap(
          await api.POST('/workspaces/{workspaceId}/whatsapp/contacts', {
            params: { path: { workspaceId: active.id } },
            body: {
              wa_id: f.wa_id,
              name: f.name || null,
              tags: f.tags
                .split(',')
                .map((x) => x.trim())
                .filter(Boolean),
            },
          }),
        ).data,
      { onSuccess: (c) => onCreated((c as { id: string }).id) },
    )
  }
  return (
    <Dialog
      open
      onOpenChange={(o) => !o && onClose()}
      title={t('wa.contacts.add')}
      description={t('wa.contacts.addNote')}
    >
      <form noValidate onSubmit={submit} className="flex flex-col gap-3">
        <TextField
          label={t('wa.contacts.number')}
          hint={t('wa.contacts.numberHint')}
          value={f.wa_id}
          onChange={(e) => setF({ ...f, wa_id: e.target.value })}
          error={errors.wa_id?.[0]}
        />
        <TextField
          label={t('wa.contacts.name')}
          value={f.name}
          onChange={(e) => setF({ ...f, name: e.target.value })}
        />
        <TextField
          label={t('wa.contacts.tags')}
          hint={t('wa.commaHint')}
          value={f.tags}
          onChange={(e) => setF({ ...f, tags: e.target.value })}
        />
        {Object.keys(errors).length === 0 && <FormAlert error={action.error} />}
        <div className="flex justify-end gap-2">
          <Button variant="ghost" onClick={onClose}>
            {t('common.cancel')}
          </Button>
          <Button type="submit" variant="primary" loading={action.isPending}>
            {t('wa.contacts.add')}
          </Button>
        </div>
      </form>
    </Dialog>
  )
}

function ContactDialog({ id, onClose }: { id: string; onClose: () => void }) {
  const { t, i18n } = useTranslation()
  const { active } = useWorkspace()
  const contact = useWaContact(active.id, id)
  const action = useWaAction(active.id)
  const [f, setF] = useState({
    purpose: 'marketing',
    status: 'granted',
    method: 'web_form',
    source: '',
    notice_version: '',
    evidence: '',
  })
  const errors = action.error instanceof ApiError ? action.error.fieldErrors : {}
  const c = contact.data
  const path = { params: { path: { workspaceId: active.id, contactId: id } } }
  const record = (e: FormEvent) => {
    e.preventDefault()
    action.mutate(async () =>
      unwrap(
        await api.POST('/workspaces/{workspaceId}/whatsapp/contacts/{contactId}/consent', {
          ...path,
          body: {
            purpose: f.purpose as 'marketing',
            status: f.status as 'granted',
            method: f.method as 'web_form',
            source: f.source || null,
            notice_version: f.notice_version || null,
            evidence: f.evidence || null,
          },
        }),
      ),
    )
  }

  return (
    <Dialog
      open
      onOpenChange={(o) => !o && onClose()}
      title={c ? (c.name ?? `+${c.wa_id}`) : t('wa.contacts.open')}
      className="w-[min(40rem,calc(100vw-2rem))]"
    >
      {!c ? (
        <LoadingState />
      ) : (
        <div className="flex flex-col gap-4">
          <p className="text-sm text-fg-muted">
            +{c.wa_id}
            {c.tags.length ? ` · ${c.tags.join(', ')}` : ''}
          </p>
          <div className="flex flex-wrap items-center gap-2 text-sm">
            {c.suppressed ? (
              <span className="font-medium text-danger">{t('wa.contacts.isSuppressed')}</span>
            ) : (
              <span>{t('wa.contacts.notSuppressed')}</span>
            )}
            <Button
              size="sm"
              variant="ghost"
              onClick={() =>
                action.mutate(async () =>
                  unwrap(
                    await api.POST(
                      '/workspaces/{workspaceId}/whatsapp/contacts/{contactId}/suppression',
                      { ...path, body: { suppressed: !c.suppressed, note: null } },
                    ),
                  ),
                )
              }
            >
              {c.suppressed ? t('wa.contacts.lift') : t('wa.contacts.suppress')}
            </Button>
          </div>
          <form
            noValidate
            onSubmit={record}
            className="flex flex-col gap-3 rounded-control border border-border p-3"
          >
            <p className="text-sm font-medium">{t('wa.contacts.record')}</p>
            <div className="grid gap-3 sm:grid-cols-3">
              <NativeSelect
                label={t('wa.contacts.purpose')}
                value={f.purpose}
                onChange={(e) => setF({ ...f, purpose: e.target.value })}
                options={PURPOSES.map((p) => ({ value: p, label: t(`wa.purposes.${p}`) }))}
              />
              <NativeSelect
                label={t('wa.contacts.status')}
                value={f.status}
                onChange={(e) => setF({ ...f, status: e.target.value })}
                options={[
                  { value: 'granted', label: t('wa.contacts.granted') },
                  { value: 'withdrawn', label: t('wa.contacts.withdrawn') },
                ]}
              />
              <NativeSelect
                label={t('wa.contacts.method')}
                value={f.method}
                onChange={(e) => setF({ ...f, method: e.target.value })}
                options={METHODS.map((m) => ({ value: m, label: t(`wa.methods.${m}`) }))}
              />
            </div>
            <div className="grid gap-3 sm:grid-cols-2">
              <TextField
                label={t('wa.contacts.source')}
                value={f.source}
                onChange={(e) => setF({ ...f, source: e.target.value })}
              />
              <TextField
                label={t('wa.contacts.notice')}
                value={f.notice_version}
                onChange={(e) => setF({ ...f, notice_version: e.target.value })}
              />
            </div>
            <TextField
              label={t('wa.contacts.evidence')}
              hint={t('wa.contacts.evidenceHint')}
              value={f.evidence}
              onChange={(e) => setF({ ...f, evidence: e.target.value })}
              error={errors.evidence?.[0]}
            />
            {Object.keys(errors).length === 0 && <FormAlert error={action.error} />}
            <div>
              <Button type="submit" size="sm" variant="primary" loading={action.isPending}>
                {t('wa.contacts.save')}
              </Button>
            </div>
          </form>
          <div>
            <p className="mb-1 text-sm font-medium">{t('wa.contacts.history')}</p>
            {(c.consent_history ?? []).length === 0 ? (
              <p className="text-sm text-fg-muted">{t('wa.contacts.noHistory')}</p>
            ) : (
              <ul className="flex flex-col gap-1 text-sm">
                {c.consent_history?.map((r) => (
                  <li key={r.id}>
                    <span className="font-medium">
                      {t(`wa.purposes.${r.purpose as 'marketing'}`)}:{' '}
                      {r.status === 'granted'
                        ? t('wa.contacts.granted')
                        : t('wa.contacts.withdrawn')}
                    </span>
                    <span className="text-fg-muted">
                      {' '}
                      ·{' '}
                      {new Date(r.occurred_at).toLocaleString(i18n.language, {
                        dateStyle: 'medium',
                        timeStyle: 'short',
                      })}{' '}
                      · {r.method.replace(/_/g, ' ')}
                      {r.evidence ? ` · ${r.evidence}` : ''}
                      {r.recorded_by ? ` · ${r.recorded_by}` : ''}
                    </span>
                  </li>
                ))}
              </ul>
            )}
          </div>
        </div>
      )}
    </Dialog>
  )
}
