import { CircleCheck, CircleX, MapPin, RefreshCw } from 'lucide-react'
import { useState, type FormEvent } from 'react'
import { useTranslation } from 'react-i18next'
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
import { TextArea } from '../../components/ui/TextArea.tsx'
import { TextField } from '../../components/ui/TextField.tsx'
import { api, ApiError, unwrap } from '../../lib/api.ts'
import { useDocumentTitle } from '../../lib/hooks/useDocumentTitle.ts'
import { useBrands } from '../brands/brandsApi.ts'
import { useWorkspace } from '../workspaces/workspaceStore.ts'
import {
  useGbpAction,
  useGbpLocation,
  useGbpOverview,
  type GbpLocation,
  type GbpOverview,
} from './gbpApi.ts'

/** Local presence (LOCAL_PRESENCE_AND_REPUTATION.md §5): policy gate, locations, profiles and changes. */
export function LocalPresencePage() {
  const { t } = useTranslation()
  useDocumentTitle(t('nav.modules.localPresence.label'))
  const { active, can } = useWorkspace()
  const overview = useGbpOverview(active.id)
  const [open, setOpen] = useState<string | null>(null)

  if (!active.features.includes('gbp')) {
    return (
      <div className="page-frame">
        <EmptyState icon={MapPin} title={t('gbp.offTitle')} body={t('gbp.offBody')} />
      </div>
    )
  }
  if (overview.isPending) return <LoadingState />
  if (!overview.data)
    return (
      <div className="page-frame">
        <FormAlert error={overview.error} />
      </div>
    )
  const o = overview.data

  return (
    <div className="page-frame">
      <PageHeader title={t('nav.modules.localPresence.label')} description={t('gbp.description')} />
      <PolicyNotice overview={o} />
      <div className="grid gap-5 lg:grid-cols-[minmax(0,1fr)_20rem]">
        <div className="flex flex-col gap-5">
          {o.connection ? (
            <Locations overview={o} onOpen={setOpen} />
          ) : can('connection.manage') ? (
            <Connect />
          ) : (
            <EmptyState icon={MapPin} title={t('gbp.notConnectedTitle')} body={t('gbp.askAdmin')} />
          )}
        </div>
        <div className="flex flex-col gap-5">
          {o.connection && <Connection overview={o} />}
          <Capabilities overview={o} />
        </div>
      </div>
      {open && <LocationDialog id={open} onClose={() => setOpen(null)} />}
    </div>
  )
}

export function PolicyNotice({ overview: o }: { overview: GbpOverview }) {
  const { t } = useTranslation()
  if (o.policy.gate === 'cleared' && !o.connection?.fixture) return null
  return (
    <div className="mb-5">
      <Notice tone="warning">
        {t('gbp.gateNotice', { date: o.policy.checked_on })}{' '}
        <a className="underline" href={o.policy.manage_url} target="_blank" rel="noreferrer">
          {t('gbp.openGoogle')}
        </a>
      </Notice>
    </div>
  )
}

function Connect() {
  const { t } = useTranslation()
  const { active } = useWorkspace()
  const action = useGbpAction(active.id)
  const [attest, setAttest] = useState(false)
  const submit = (e: FormEvent) => {
    e.preventDefault()
    action.mutate(async () =>
      unwrap(
        await api.POST('/workspaces/{workspaceId}/local-presence/connections', {
          params: { path: { workspaceId: active.id } },
          body: { provider: 'fixture', attestation: attest },
        }),
      ),
    )
  }
  return (
    <Card title={t('gbp.connect.title')}>
      <form noValidate onSubmit={submit} className="flex flex-col gap-3">
        <p className="text-sm text-fg-muted">{t('gbp.connect.note')}</p>
        <label className="flex items-start gap-2 text-sm">
          <input
            type="checkbox"
            className="mt-1"
            checked={attest}
            onChange={(e) => setAttest(e.target.checked)}
          />
          {t('gbp.connect.attestation')}
        </label>
        <FormAlert error={action.error} />
        <div>
          <Button
            type="submit"
            variant="primary"
            loading={action.isPending}
            unavailableReason={!attest ? t('gbp.connect.attestFirst') : undefined}
          >
            {t('gbp.connect.button')}
          </Button>
        </div>
      </form>
    </Card>
  )
}

function Connection({ overview: o }: { overview: GbpOverview }) {
  const { t, i18n } = useTranslation()
  const { active, can } = useWorkspace()
  const action = useGbpAction(active.id)
  const [confirming, setConfirming] = useState(false)
  const c = o.connection
  if (!c) return null
  const path = { params: { path: { workspaceId: active.id, connectionId: c.id } } }
  return (
    <Card title={t('gbp.connection.title')}>
      <div className="flex flex-col gap-2 text-sm">
        <p className="font-medium">{c.account_name}</p>
        {c.fixture && <StatusBadge tone="info">{t('gbp.connection.fixture')}</StatusBadge>}
        <p className="text-xs text-fg-muted">
          {c.last_synced_at
            ? t('gbp.connection.synced', {
                date: new Date(c.last_synced_at).toLocaleString(i18n.language, {
                  dateStyle: 'medium',
                  timeStyle: 'short',
                }),
              })
            : t('gbp.connection.neverSynced')}
        </p>
        <p className="text-xs text-fg-muted">
          {t('gbp.connection.attested', { name: c.attested_by ?? '' })}
        </p>
        <FormAlert error={action.error} />
        <div className="flex flex-wrap gap-2">
          {(can('location.manage') || can('review.reply')) && (
            <Button
              size="sm"
              icon={<RefreshCw aria-hidden className="size-4" />}
              loading={action.isPending}
              onClick={() =>
                action.mutate(async () =>
                  unwrap(
                    await api.POST(
                      '/workspaces/{workspaceId}/local-presence/connections/{connectionId}/sync',
                      path,
                    ),
                  ),
                )
              }
            >
              {t('gbp.connection.sync')}
            </Button>
          )}
          {can('connection.manage') && (
            <Button size="sm" variant="ghost" onClick={() => setConfirming(true)}>
              {t('gbp.connection.disconnect')}
            </Button>
          )}
        </div>
      </div>
      {confirming && (
        <Dialog
          open
          onOpenChange={(v) => !v && setConfirming(false)}
          title={t('gbp.connection.disconnectTitle')}
          description={t('gbp.connection.disconnectNote')}
          footer={
            <>
              <Button variant="ghost" onClick={() => setConfirming(false)}>
                {t('common.cancel')}
              </Button>
              <Button
                variant="primary"
                loading={action.isPending}
                onClick={() =>
                  action.mutate(
                    async () =>
                      unwrap(
                        await api.DELETE(
                          '/workspaces/{workspaceId}/local-presence/connections/{connectionId}',
                          path,
                        ),
                      ),
                    { onSuccess: () => setConfirming(false) },
                  )
                }
              >
                {t('gbp.connection.disconnectConfirm')}
              </Button>
            </>
          }
        >
          <p className="text-sm">{t('gbp.connection.disconnectBody')}</p>
        </Dialog>
      )}
    </Card>
  )
}

function Capabilities({ overview: o }: { overview: GbpOverview }) {
  const { t } = useTranslation()
  // When every unavailable capability has the same reason ("Connect a profile first."), say it
  // once at the top instead of under each item.
  const reasons = new Set(o.capabilities.filter((c) => !c.available).map((c) => c.reason ?? ''))
  const shared = reasons.size === 1 ? [...reasons][0] : null
  return (
    <Card title={t('gbp.capabilities')}>
      {shared && <p className="-mt-2 mb-3 text-xs text-fg-subtle">{shared}</p>}
      <ul className="flex flex-col gap-1.5 text-[13px]">
        {o.capabilities.map((c) => (
          <li key={c.key} className="flex items-start gap-2">
            {c.available ? (
              <CircleCheck aria-hidden className="mt-0.5 size-3.5 shrink-0 text-success" />
            ) : (
              <CircleX aria-hidden className="mt-0.5 size-3.5 shrink-0 text-fg-subtle" />
            )}
            <span>
              <span className={c.available ? 'text-fg' : 'text-fg-muted'}>{c.label}</span>
              <span className="sr-only">
                {c.available ? t('gbp.available') : t('gbp.unavailable')}
              </span>
              {c.reason && !shared && (
                <span className="block text-xs text-fg-subtle">{c.reason}</span>
              )}
            </span>
          </li>
        ))}
      </ul>
    </Card>
  )
}

function Locations({
  overview: o,
  onOpen,
}: {
  overview: GbpOverview
  onOpen: (id: string) => void
}) {
  const { t, i18n } = useTranslation()
  const { active, can } = useWorkspace()
  const action = useGbpAction(active.id)
  return (
    <Card title={t('gbp.locations.title')}>
      <p className="mb-3 text-sm text-fg-muted">{t('gbp.locations.note')}</p>
      <FormAlert error={action.error} />
      <div className="overflow-x-auto">
        <table className="w-full text-sm">
          <caption className="sr-only">{t('gbp.locations.title')}</caption>
          <thead className="text-xs text-fg-muted">
            <tr className="border-b border-border">
              <th scope="col" className="py-2 pe-3 text-start font-medium">
                {t('gbp.locations.name')}
              </th>
              <th scope="col" className="py-2 pe-3 text-start font-medium">
                {t('gbp.locations.status')}
              </th>
              <th scope="col" className="py-2 pe-3 text-start font-medium">
                {t('gbp.locations.rating')}
              </th>
              <th scope="col" className="py-2 pe-3 text-start font-medium">
                {t('gbp.locations.managed')}
              </th>
              <th scope="col" className="py-2">
                <span className="sr-only">{t('gbp.locations.open')}</span>
              </th>
            </tr>
          </thead>
          <tbody>
            {o.locations.map((l) => (
              <tr key={l.id} className="border-b border-border last:border-0">
                <td className="py-2 pe-3">
                  <span className="font-medium">{l.title}</span>
                  {l.group_name && (
                    <span className="block text-xs text-fg-muted">{l.group_name}</span>
                  )}
                </td>
                <td className="py-2 pe-3">
                  <StatusBadge tone={l.verified ? 'success' : 'warning'}>
                    {l.verified ? t('gbp.locations.verified') : t('gbp.locations.unverified')}
                  </StatusBadge>
                </td>
                <td className="py-2 pe-3 tabular-nums">
                  {l.reviews && l.reviews.average !== null
                    ? t('gbp.locations.average', {
                        average: l.reviews.average.toLocaleString(i18n.language),
                        count: l.reviews.count,
                      })
                    : '—'}
                </td>
                <td className="py-2 pe-3">
                  <input
                    type="checkbox"
                    aria-label={t('gbp.locations.manage', { title: l.title })}
                    checked={l.managed}
                    disabled={!can('location.manage') || action.isPending}
                    onChange={() =>
                      action.mutate(async () =>
                        unwrap(
                          await api.PATCH(
                            '/workspaces/{workspaceId}/local-presence/locations/{locationId}',
                            {
                              params: { path: { workspaceId: active.id, locationId: l.id } },
                              body: { managed: !l.managed },
                            },
                          ),
                        ),
                      )
                    }
                  />
                </td>
                <td className="py-2 text-end">
                  <Button size="sm" variant="ghost" onClick={() => onOpen(l.id)}>
                    {t('gbp.locations.open')}
                  </Button>
                </td>
              </tr>
            ))}
          </tbody>
        </table>
      </div>
    </Card>
  )
}

const FIELDS = ['description', 'phone', 'website', 'hours', 'open_status'] as const

function LocationDialog({ id, onClose }: { id: string; onClose: () => void }) {
  const { t, i18n } = useTranslation()
  const { active, can } = useWorkspace()
  const location = useGbpLocation(active.id, id)
  const l = location.data
  return (
    <Dialog
      open
      onOpenChange={(v) => !v && onClose()}
      title={l?.title ?? t('gbp.locations.open')}
      className="w-[min(46rem,calc(100vw-2rem))]"
    >
      {!l ? (
        <LoadingState />
      ) : (
        <div className="flex flex-col gap-4">
          <Assign location={l} />
          <section aria-labelledby="gbp-profile" className="flex flex-col gap-2">
            <h3 id="gbp-profile" className="text-sm font-semibold">
              {t('gbp.profile.title')}
            </h3>
            {l.profile ? (
              <dl className="grid grid-cols-[9rem_minmax(0,1fr)] gap-x-3 gap-y-1 text-sm">
                {['categories', 'address', ...FIELDS].map((k) => {
                  const v = (l.profile as Record<string, unknown>)[k]
                  return (
                    <div key={k} className="contents">
                      <dt className="text-fg-muted">{t(`gbp.profile.fields.${k as 'phone'}`)}</dt>
                      <dd className="break-words">
                        {Array.isArray(v) ? v.join(', ') : String(v ?? '') || '—'}
                      </dd>
                    </div>
                  )
                })}
              </dl>
            ) : (
              <p className="text-sm text-fg-muted">{t('gbp.profile.expired')}</p>
            )}
            {l.retrieved_at && (
              <p className="text-xs text-fg-muted">
                {t('gbp.profile.attribution', {
                  retrieved: new Date(l.retrieved_at).toLocaleString(i18n.language, {
                    dateStyle: 'medium',
                    timeStyle: 'short',
                  }),
                  expires: new Date(l.retention_expires_at ?? l.retrieved_at).toLocaleDateString(
                    i18n.language,
                    { dateStyle: 'medium' },
                  ),
                })}
              </p>
            )}
          </section>
          <section aria-labelledby="gbp-health" className="flex flex-col gap-2">
            <h3 id="gbp-health" className="text-sm font-semibold">
              {t('gbp.health.title')}
            </h3>
            <ul className="flex flex-col gap-1 text-sm">
              {l.health?.map((h) => (
                <li key={h.key} className="flex items-start gap-2">
                  {h.ok ? (
                    <CircleCheck aria-hidden className="mt-0.5 size-4 shrink-0 text-success" />
                  ) : (
                    <CircleX aria-hidden className="mt-0.5 size-4 shrink-0 text-warning" />
                  )}
                  <span>{h.message}</span>
                </li>
              ))}
            </ul>
            <p className="text-xs text-fg-muted">{t('gbp.health.note')}</p>
          </section>
          {can('location.manage') && l.verified && l.profile && <ChangeForm location={l} />}
          {(l.changes ?? []).length > 0 && <Changes location={l} />}
        </div>
      )}
    </Dialog>
  )
}

function Assign({ location: l }: { location: GbpLocation }) {
  const { t } = useTranslation()
  const { active, can } = useWorkspace()
  const brands = useBrands(active.id)
  const action = useGbpAction(active.id)
  const [f, setF] = useState({ brand_id: l.brand_id ?? '', group_name: l.group_name ?? '' })
  if (!can('location.manage')) return null
  return (
    <form
      noValidate
      className="grid items-end gap-2 sm:grid-cols-[minmax(0,1fr)_minmax(0,1fr)_auto]"
      onSubmit={(e) => {
        e.preventDefault()
        action.mutate(async () =>
          unwrap(
            await api.PATCH('/workspaces/{workspaceId}/local-presence/locations/{locationId}', {
              params: { path: { workspaceId: active.id, locationId: l.id } },
              body: { brand_id: f.brand_id || null, group_name: f.group_name || null },
            }),
          ),
        )
      }}
    >
      <NativeSelect
        label={t('gbp.assign.brand')}
        value={f.brand_id}
        onChange={(e) => setF({ ...f, brand_id: e.target.value })}
        options={[
          { value: '', label: t('gbp.assign.noBrand') },
          ...(brands.data ?? []).map((b) => ({ value: b.id, label: b.name })),
        ]}
      />
      <TextField
        label={t('gbp.assign.group')}
        value={f.group_name}
        maxLength={80}
        onChange={(e) => setF({ ...f, group_name: e.target.value })}
      />
      <Button type="submit" size="sm" loading={action.isPending}>
        {t('gbp.assign.save')}
      </Button>
    </form>
  )
}

function ChangeForm({ location: l }: { location: GbpLocation }) {
  const { t } = useTranslation()
  const { active } = useWorkspace()
  const action = useGbpAction(active.id)
  const profile = (l.profile ?? {}) as Record<string, unknown>
  const [f, setF] = useState<Record<string, string>>(
    Object.fromEntries(FIELDS.map((k) => [k, String(profile[k] ?? '')])),
  )
  const [note, setNote] = useState('')
  const errors = action.error instanceof ApiError ? action.error.fieldErrors : {}
  const changed = Object.fromEntries(
    Object.entries(f).filter(([k, v]) => v !== String(profile[k] ?? '')),
  )
  return (
    <form
      noValidate
      className="flex flex-col gap-3 rounded-control border border-border p-3"
      onSubmit={(e) => {
        e.preventDefault()
        action.mutate(async () =>
          unwrap(
            await api.POST(
              '/workspaces/{workspaceId}/local-presence/locations/{locationId}/changes',
              {
                params: { path: { workspaceId: active.id, locationId: l.id } },
                body: { changes: changed, note: note || null },
              },
            ),
          ),
        )
      }}
    >
      <p className="text-sm font-semibold">{t('gbp.change.title')}</p>
      <p className="text-xs text-fg-muted">{t('gbp.change.note')}</p>
      <TextArea
        label={t('gbp.profile.fields.description')}
        rows={3}
        maxLength={750}
        value={f.description ?? ''}
        onChange={(e) => setF({ ...f, description: e.target.value })}
        error={errors['changes.description']?.[0]}
      />
      <div className="grid gap-3 sm:grid-cols-2">
        <TextField
          label={t('gbp.profile.fields.phone')}
          value={f.phone ?? ''}
          onChange={(e) => setF({ ...f, phone: e.target.value })}
          error={errors['changes.phone']?.[0]}
        />
        <TextField
          label={t('gbp.profile.fields.website')}
          value={f.website ?? ''}
          onChange={(e) => setF({ ...f, website: e.target.value })}
          error={errors['changes.website']?.[0]}
        />
        <TextField
          label={t('gbp.profile.fields.hours')}
          value={f.hours ?? ''}
          onChange={(e) => setF({ ...f, hours: e.target.value })}
          error={errors['changes.hours']?.[0]}
        />
        <NativeSelect
          label={t('gbp.profile.fields.open_status')}
          value={f.open_status ?? 'OPEN'}
          onChange={(e) => setF({ ...f, open_status: e.target.value })}
          options={[
            { value: 'OPEN', label: t('gbp.change.open') },
            { value: 'CLOSED_TEMPORARILY', label: t('gbp.change.closed') },
          ]}
        />
      </div>
      <TextField
        label={t('gbp.change.why')}
        value={note}
        maxLength={500}
        onChange={(e) => setNote(e.target.value)}
      />
      {Object.keys(errors).length === 0 && <FormAlert error={action.error} />}
      <div>
        <Button
          type="submit"
          size="sm"
          loading={action.isPending}
          unavailableReason={
            Object.keys(changed).length === 0 ? t('gbp.change.nothing') : undefined
          }
        >
          {t('gbp.change.draft')}
        </Button>
      </div>
    </form>
  )
}

function Changes({ location: l }: { location: GbpLocation }) {
  const { t, i18n } = useTranslation()
  const { active, can } = useWorkspace()
  const action = useGbpAction(active.id)
  const [consent, setConsent] = useState<Record<string, boolean>>({})
  return (
    <section aria-labelledby="gbp-changes" className="flex flex-col gap-2">
      <h3 id="gbp-changes" className="text-sm font-semibold">
        {t('gbp.change.list')}
      </h3>
      <ul className="flex flex-col gap-2">
        {(l.changes ?? []).map((c) => (
          <li
            key={c.id}
            className="flex flex-col gap-2 rounded-control border border-border p-2 text-sm"
          >
            <div className="flex items-center justify-between gap-2">
              <span>
                {Object.keys(c.changes)
                  .map((k) => t(`gbp.profile.fields.${k as 'phone'}`))
                  .join(', ')}
              </span>
              <StatusBadge
                tone={
                  c.status === 'applied'
                    ? 'success'
                    : c.status === 'failed'
                      ? 'danger'
                      : c.status === 'submitted'
                        ? 'pending'
                        : 'info'
                }
              >
                {t(`gbp.change.status.${c.status}`)}
              </StatusBadge>
            </div>
            <p className="text-xs text-fg-muted">
              {new Date(c.created_at).toLocaleString(i18n.language, {
                dateStyle: 'medium',
                timeStyle: 'short',
              })}
              {c.created_by ? ` · ${c.created_by}` : ''}
              {c.consent_by ? ` · ${t('gbp.change.sentBy', { name: c.consent_by })}` : ''}
              {c.note ? ` · ${c.note}` : ''}
            </p>
            {c.error && <p className="text-xs text-danger">{c.error}</p>}
            {c.status === 'draft' && can('location.manage') && (
              <div className="flex flex-wrap items-center gap-2">
                <label className="flex items-center gap-2 text-xs">
                  <input
                    type="checkbox"
                    checked={consent[c.id] ?? false}
                    onChange={(e) => setConsent({ ...consent, [c.id]: e.target.checked })}
                  />
                  {t('gbp.change.consent')}
                </label>
                <Button
                  size="sm"
                  variant="primary"
                  loading={action.isPending}
                  unavailableReason={!consent[c.id] ? t('gbp.change.consentFirst') : undefined}
                  onClick={() =>
                    action.mutate(async () =>
                      unwrap(
                        await api.POST(
                          '/workspaces/{workspaceId}/local-presence/changes/{changeId}/submit',
                          {
                            params: { path: { workspaceId: active.id, changeId: c.id } },
                            body: { consent: true },
                          },
                        ),
                      ),
                    )
                  }
                >
                  {t('gbp.change.send')}
                </Button>
                <Button
                  size="sm"
                  variant="ghost"
                  onClick={() =>
                    action.mutate(async () =>
                      unwrap(
                        await api.DELETE(
                          '/workspaces/{workspaceId}/local-presence/changes/{changeId}',
                          { params: { path: { workspaceId: active.id, changeId: c.id } } },
                        ),
                      ),
                    )
                  }
                >
                  {t('gbp.change.discard')}
                </Button>
              </div>
            )}
          </li>
        ))}
      </ul>
      <FormAlert error={action.error} />
    </section>
  )
}
