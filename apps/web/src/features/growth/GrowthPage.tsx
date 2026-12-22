import { Rocket, Trash2 } from 'lucide-react'
import { useState, type FormEvent } from 'react'
import { useTranslation } from 'react-i18next'
import { Link, useSearchParams } from 'react-router'
import { PageHeader } from '../../app/pages/PageHeader.tsx'
import { EmptyState } from '../../components/states/EmptyState.tsx'
import { LoadingState } from '../../components/states/LoadingState.tsx'
import { Button } from '../../components/ui/Button.tsx'
import { Card } from '../../components/ui/Card.tsx'
import { Dialog } from '../../components/ui/Dialog.tsx'
import { FormAlert } from '../../components/ui/FormAlert.tsx'
import { IconButton } from '../../components/ui/IconButton.tsx'
import { NativeSelect } from '../../components/ui/NativeSelect.tsx'
import { Notice } from '../../components/ui/Notice.tsx'
import { StatusBadge } from '../../components/ui/StatusBadge.tsx'
import { Tabs } from '../../components/ui/Tabs.tsx'
import { TextArea } from '../../components/ui/TextArea.tsx'
import { TextField } from '../../components/ui/TextField.tsx'
import { api, ApiError, unwrap } from '../../lib/api.ts'
import { useDocumentTitle } from '../../lib/hooks/useDocumentTitle.ts'
import { useBrands } from '../brands/brandsApi.ts'
import { useWorkspace } from '../workspaces/workspaceStore.ts'
import {
  PLAN_SERVICES,
  useGrowthAction,
  useGrowthActivity,
  useGrowthAssets,
  useGrowthCandidates,
  useGrowthCosts,
  useGrowthMap,
  useGrowthMetrics,
  useGrowthPlan,
  useGrowthPlans,
  useGrowthUsage,
  type GrowthObject,
  type PlanService,
} from './growthApi.ts'

const TABS = ['map', 'plans', 'metrics', 'assets', 'activity', 'usage'] as const

/** Growth hub (E18): one place to see and plan across services, without bypassing any module. */
export function GrowthPage() {
  const { t } = useTranslation()
  useDocumentTitle(t('nav.modules.growthHub.label'))
  const { active } = useWorkspace()
  const brands = useBrands(active.id)
  const [params, setParams] = useSearchParams()
  const [brand, setBrand] = useState('')
  const requested = params.get('tab') ?? ''
  const tab = (TABS as readonly string[]).includes(requested) ? requested : 'map'
  const b = brand || null

  if (!active.features.includes('growth')) {
    return (
      <div className="mx-auto w-full max-w-6xl px-4 py-6 md:px-8 md:py-8">
        <EmptyState icon={Rocket} title={t('growth.offTitle')} body={t('growth.offBody')} />
      </div>
    )
  }

  return (
    <div className="mx-auto w-full max-w-7xl px-4 py-7 md:px-8 md:py-9">
      <PageHeader
        eyebrow={t('nav.groups.growth')}
        title={t('nav.modules.growthHub.label')}
        description={t('growth.description')}
      />
      <div className="mb-4 w-64">
        <NativeSelect
          label={t('growth.brand')}
          value={brand}
          onChange={(e) => setBrand(e.target.value)}
          options={[
            { value: '', label: t('growth.allBrands') },
            ...(brands.data ?? []).map((x) => ({ value: x.id, label: x.name })),
          ]}
        />
      </div>
      <Tabs
        label={t('nav.modules.growthHub.label')}
        value={tab}
        onValueChange={(v) => setParams(v === 'map' ? {} : { tab: v }, { replace: true })}
        tabs={TABS.map((k) => ({
          value: k,
          label: t(`growth.tabs.${k}`),
          content:
            k !== tab ? null : k === 'map' ? (
              <ServiceMap brand={b} />
            ) : k === 'plans' ? (
              <Plans brand={b} />
            ) : k === 'metrics' ? (
              <Metrics brand={b} />
            ) : k === 'assets' ? (
              <Assets brand={b} />
            ) : k === 'activity' ? (
              <Activity brand={b} />
            ) : (
              <Usage />
            ),
        }))}
      />
    </div>
  )
}

function ObjectLink({ o }: { o: GrowthObject }) {
  const { t } = useTranslation()
  return (
    <span className="flex flex-wrap items-center gap-x-2">
      {o.link ? (
        <Link to={o.link} className="font-medium hover:underline">
          {o.title}
        </Link>
      ) : (
        <span className="font-medium">{o.title}</span>
      )}
      <span className="text-xs text-fg-muted">
        {t(`growth.status.${o.status as 'active'}`, { defaultValue: o.status.replace(/_/g, ' ') })}
      </span>
    </span>
  )
}

function ServiceMap({ brand }: { brand: string | null }) {
  const { t } = useTranslation()
  const { active } = useWorkspace()
  const map = useGrowthMap(active.id, brand)
  if (map.isPending) return <LoadingState />
  if (!map.data) return <FormAlert error={map.error} />
  return (
    <div className="flex flex-col gap-4">
      <p className="text-sm text-fg-muted">{t('growth.map.note')}</p>
      {map.data.brands.map((b) => (
        <Card key={b.id ?? 'none'} title={b.id ? b.name : t('growth.map.unassigned')}>
          <div className="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
            {map.data.services.map((s) => (
              <section
                key={s}
                aria-label={`${b.id ? b.name : t('growth.map.unassigned')}: ${t(`growth.services.${s as 'website'}`)}`}
              >
                <h3 className="mb-1 text-xs font-semibold text-fg-muted uppercase">
                  {t(`growth.services.${s as 'website'}`)}
                </h3>
                {(b.channels[s] ?? []).length === 0 ? (
                  <p className="text-sm text-fg-muted">—</p>
                ) : (
                  <ul className="flex flex-col gap-1 text-sm">
                    {b.channels[s]?.map((o) => (
                      <li key={o.id}>
                        <ObjectLink o={o} />
                      </li>
                    ))}
                  </ul>
                )}
              </section>
            ))}
          </div>
          {b.id && (
            <p className="mt-3 text-xs text-fg-muted">
              {t('growth.map.posts', { count: b.content })}
            </p>
          )}
        </Card>
      ))}
    </div>
  )
}

function Plans({ brand }: { brand: string | null }) {
  const { t, i18n } = useTranslation()
  const { active, can } = useWorkspace()
  const plans = useGrowthPlans(active.id)
  const [open, setOpen] = useState<string | null>(null)
  const [creating, setCreating] = useState(false)
  const list = (plans.data ?? []).filter((p) => brand === null || p.brand_id === brand)
  const date = (d: string | null) =>
    d ? new Date(`${d}T00:00:00`).toLocaleDateString(i18n.language, { dateStyle: 'medium' }) : '…'
  return (
    <div className="flex flex-col gap-4">
      <p className="text-sm text-fg-muted">{t('growth.plans.note')}</p>
      {can('growth.manage') && (
        <div>
          <Button variant="primary" onClick={() => setCreating(true)}>
            {t('growth.plans.new')}
          </Button>
        </div>
      )}
      {plans.isPending ? (
        <LoadingState />
      ) : list.length === 0 ? (
        <EmptyState
          icon={Rocket}
          title={t('growth.plans.emptyTitle')}
          body={t('growth.plans.emptyBody')}
        />
      ) : (
        <ul className="grid gap-3 md:grid-cols-2">
          {list.map((p) => (
            <li key={p.id}>
              <button
                type="button"
                onClick={() => setOpen(p.id)}
                className="flex h-full w-full flex-col gap-1 rounded-card border border-border bg-surface p-4 text-start hover:border-accent"
              >
                <span className="flex items-center justify-between gap-2">
                  <span className="font-medium">{p.name}</span>
                  <StatusBadge
                    tone={
                      p.status === 'active' ? 'success' : p.status === 'done' ? 'info' : 'pending'
                    }
                  >
                    {t(`growth.plans.status.${p.status}`)}
                  </StatusBadge>
                </span>
                <span className="text-xs text-fg-muted">
                  {p.starts_on || p.ends_on ? `${date(p.starts_on)} – ${date(p.ends_on)} · ` : ''}
                  {t('growth.plans.items', { count: p.item_count ?? 0 })}
                </span>
                {p.goal && <span className="line-clamp-2 text-sm">{p.goal}</span>}
              </button>
            </li>
          ))}
        </ul>
      )}
      {creating && (
        <PlanForm
          brand={brand}
          onClose={() => setCreating(false)}
          onSaved={(id) => {
            setCreating(false)
            setOpen(id)
          }}
        />
      )}
      {open && <PlanDialog id={open} onClose={() => setOpen(null)} />}
    </div>
  )
}

function PlanForm({
  brand,
  onClose,
  onSaved,
}: {
  brand: string | null
  onClose: () => void
  onSaved: (id: string) => void
}) {
  const { t } = useTranslation()
  const { active } = useWorkspace()
  const brands = useBrands(active.id)
  const action = useGrowthAction(active.id)
  const [f, setF] = useState({
    name: '',
    brand_id: brand ?? '',
    goal: '',
    starts_on: '',
    ends_on: '',
  })
  const errors = action.error instanceof ApiError ? action.error.fieldErrors : {}
  const submit = (e: FormEvent) => {
    e.preventDefault()
    action.mutate(
      async () =>
        unwrap(
          await api.POST('/workspaces/{workspaceId}/growth/plans', {
            params: { path: { workspaceId: active.id } },
            body: {
              name: f.name,
              brand_id: f.brand_id || null,
              goal: f.goal || null,
              starts_on: f.starts_on || null,
              ends_on: f.ends_on || null,
            },
          }),
        ).data,
      { onSuccess: (p) => onSaved((p as { id: string }).id) },
    )
  }
  return (
    <Dialog open onOpenChange={(o) => !o && onClose()} title={t('growth.plans.new')}>
      <form noValidate onSubmit={submit} className="flex flex-col gap-3">
        <TextField
          label={t('growth.plans.name')}
          value={f.name}
          maxLength={120}
          onChange={(e) => setF({ ...f, name: e.target.value })}
          error={errors.name?.[0]}
        />
        <NativeSelect
          label={t('growth.brand')}
          value={f.brand_id}
          onChange={(e) => setF({ ...f, brand_id: e.target.value })}
          options={[
            { value: '', label: t('growth.noBrand') },
            ...(brands.data ?? []).map((x) => ({ value: x.id, label: x.name })),
          ]}
        />
        <TextArea
          label={t('growth.plans.goal')}
          rows={2}
          maxLength={1000}
          value={f.goal}
          onChange={(e) => setF({ ...f, goal: e.target.value })}
        />
        <div className="grid gap-3 sm:grid-cols-2">
          <TextField
            label={t('growth.plans.starts')}
            type="date"
            value={f.starts_on}
            onChange={(e) => setF({ ...f, starts_on: e.target.value })}
          />
          <TextField
            label={t('growth.plans.ends')}
            type="date"
            value={f.ends_on}
            onChange={(e) => setF({ ...f, ends_on: e.target.value })}
            error={errors.ends_on?.[0]}
          />
        </div>
        {Object.keys(errors).length === 0 && <FormAlert error={action.error} />}
        <div className="flex justify-end gap-2">
          <Button variant="ghost" onClick={onClose}>
            {t('common.cancel')}
          </Button>
          <Button
            type="submit"
            variant="primary"
            loading={action.isPending}
            unavailableReason={f.name.trim() === '' ? t('growth.plans.nameFirst') : undefined}
          >
            {t('growth.plans.create')}
          </Button>
        </div>
      </form>
    </Dialog>
  )
}

function PlanDialog({ id, onClose }: { id: string; onClose: () => void }) {
  const { t } = useTranslation()
  const { active, can } = useWorkspace()
  const plan = useGrowthPlan(active.id, id)
  const action = useGrowthAction(active.id)
  const [service, setService] = useState<PlanService>('content')
  const [ref, setRef] = useState('')
  const candidates = useGrowthCandidates(
    active.id,
    service,
    plan.data?.brand_id ?? null,
    can('growth.manage'),
  )
  const p = plan.data
  const path = { workspaceId: active.id, planId: id }
  return (
    <Dialog
      open
      onOpenChange={(o) => !o && onClose()}
      title={p?.name ?? t('growth.plans.title')}
      className="w-[min(44rem,calc(100vw-2rem))]"
    >
      {!p ? (
        <LoadingState />
      ) : (
        <div className="flex flex-col gap-4">
          {p.goal && <p className="text-sm">{p.goal}</p>}
          {can('growth.manage') && (
            <div className="w-48">
              <NativeSelect
                label={t('growth.plans.state')}
                value={p.status}
                onChange={(e) => {
                  const status = e.target.value as 'active'
                  action.mutate(async () =>
                    unwrap(
                      await api.PATCH('/workspaces/{workspaceId}/growth/plans/{planId}', {
                        params: { path },
                        body: { status },
                      }),
                    ),
                  )
                }}
                options={(['planning', 'active', 'done'] as const).map((k) => ({
                  value: k,
                  label: t(`growth.plans.status.${k}`),
                }))}
              />
            </div>
          )}
          <section aria-labelledby="plan-items" className="flex flex-col gap-2">
            <h3 id="plan-items" className="text-sm font-semibold">
              {t('growth.plans.work')}
            </h3>
            {(p.items ?? []).length === 0 ? (
              <p className="text-sm text-fg-muted">{t('growth.plans.noItems')}</p>
            ) : (
              <ul className="flex flex-col gap-2">
                {p.items?.map((item) => (
                  <li
                    key={item.id}
                    className="flex items-start justify-between gap-2 rounded-control border border-border p-2 text-sm"
                  >
                    <span className="min-w-0">
                      <span className="block text-xs text-fg-muted">
                        {t(`growth.services.${item.service as 'website'}`)}
                      </span>
                      {item.object ? (
                        <ObjectLink o={item.object} />
                      ) : (
                        <span className="text-fg-muted">
                          {t(`growth.plans.itemState.${item.state as 'hidden'}`)}
                        </span>
                      )}
                      {item.note && (
                        <span className="block text-xs text-fg-muted">{item.note}</span>
                      )}
                    </span>
                    {can('growth.manage') && (
                      <IconButton
                        size="sm"
                        label={t('growth.plans.remove')}
                        icon={<Trash2 aria-hidden className="size-4" />}
                        onClick={() =>
                          action.mutate(async () =>
                            unwrap(
                              await api.DELETE(
                                '/workspaces/{workspaceId}/growth/plans/{planId}/items/{itemId}',
                                { params: { path: { ...path, itemId: item.id } } },
                              ),
                            ),
                          )
                        }
                      />
                    )}
                  </li>
                ))}
              </ul>
            )}
          </section>
          {can('growth.manage') && (
            <form
              noValidate
              className="grid items-end gap-2 sm:grid-cols-[10rem_minmax(0,1fr)_auto]"
              onSubmit={(e) => {
                e.preventDefault()
                action.mutate(
                  async () =>
                    unwrap(
                      await api.POST('/workspaces/{workspaceId}/growth/plans/{planId}/items', {
                        params: { path },
                        body: { service, ref_id: ref },
                      }),
                    ),
                  { onSuccess: () => setRef('') },
                )
              }}
            >
              <NativeSelect
                label={t('growth.plans.service')}
                value={service}
                onChange={(e) => {
                  setService(e.target.value as PlanService)
                  setRef('')
                }}
                options={PLAN_SERVICES.map((s) => ({ value: s, label: t(`growth.services.${s}`) }))}
              />
              <NativeSelect
                label={t('growth.plans.item')}
                value={ref}
                onChange={(e) => setRef(e.target.value)}
                options={[
                  {
                    value: '',
                    label: (candidates.data ?? []).length
                      ? t('growth.plans.choose')
                      : t('growth.plans.nothing'),
                  },
                  ...(candidates.data ?? []).map((o) => ({ value: o.id, label: o.title })),
                ]}
              />
              <Button
                type="submit"
                loading={action.isPending}
                unavailableReason={ref === '' ? t('growth.plans.chooseFirst') : undefined}
              >
                {t('growth.plans.add')}
              </Button>
            </form>
          )}
          <FormAlert error={action.error} />
          {can('growth.manage') && (
            <div className="border-t border-border pt-3">
              <Button
                variant="ghost"
                icon={<Trash2 aria-hidden className="size-4" />}
                onClick={() =>
                  action.mutate(
                    async () =>
                      unwrap(
                        await api.DELETE('/workspaces/{workspaceId}/growth/plans/{planId}', {
                          params: { path },
                        }),
                      ),
                    { onSuccess: onClose },
                  )
                }
              >
                {t('growth.plans.delete')}
              </Button>
            </div>
          )}
        </div>
      )}
    </Dialog>
  )
}

function Metrics({ brand }: { brand: string | null }) {
  const { t, i18n } = useTranslation()
  const { active } = useWorkspace()
  const [days, setDays] = useState(30)
  const metrics = useGrowthMetrics(active.id, days, brand)
  return (
    <div className="flex flex-col gap-4">
      <div className="flex flex-wrap items-end gap-3">
        <div className="w-40">
          <NativeSelect
            label={t('growth.metrics.period')}
            value={String(days)}
            onChange={(e) => setDays(Number(e.target.value))}
            options={[7, 30, 90].map((d) => ({
              value: String(d),
              label: t('growth.metrics.days', { count: d }),
            }))}
          />
        </div>
      </div>
      <Notice>{t('growth.metrics.note')}</Notice>
      {metrics.isPending ? (
        <LoadingState />
      ) : !metrics.data ? (
        <FormAlert error={metrics.error} />
      ) : (
        metrics.data.groups.map((g) => (
          <Card key={g.service} title={t(`growth.metricGroups.${g.service}`)}>
            <dl className="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
              {g.metrics.map((m) => (
                <div key={m.key} className="flex flex-col gap-1">
                  <dt className="text-xs text-fg-muted">{m.label}</dt>
                  <dd className="text-2xl font-semibold tabular-nums">
                    {m.value === null ? '—' : m.value.toLocaleString(i18n.language)}
                  </dd>
                  <dd className="text-xs text-fg-muted">
                    {m.definition}{' '}
                    <StatusBadge tone={m.source === 'autocanvas' ? 'success' : 'info'}>
                      {t(`growth.sources.${m.source}`)}
                    </StatusBadge>
                  </dd>
                </div>
              ))}
            </dl>
          </Card>
        ))
      )}
    </div>
  )
}

function Assets({ brand }: { brand: string | null }) {
  const { t, i18n } = useTranslation()
  const { active } = useWorkspace()
  const assets = useGrowthAssets(active.id, brand)
  if (assets.isPending) return <LoadingState />
  if (!assets.data) return <FormAlert error={assets.error} />
  return (
    <div className="flex flex-col gap-3">
      <p className="text-sm text-fg-muted">{t('growth.assets.note')}</p>
      {assets.data.length === 0 ? (
        <p className="text-sm text-fg-muted">{t('growth.assets.none')}</p>
      ) : (
        <div className="overflow-x-auto rounded-card border border-border bg-surface">
          <table className="w-full text-sm">
            <caption className="sr-only">{t('growth.tabs.assets')}</caption>
            <thead className="text-xs text-fg-muted">
              <tr className="border-b border-border">
                <th scope="col" className="px-3 py-2 text-start font-medium">
                  {t('growth.assets.file')}
                </th>
                <th scope="col" className="px-3 py-2 text-start font-medium">
                  {t('growth.assets.rights')}
                </th>
                <th scope="col" className="px-3 py-2 text-start font-medium">
                  {t('growth.assets.licence')}
                </th>
                <th scope="col" className="px-3 py-2 text-start font-medium">
                  {t('growth.assets.used')}
                </th>
              </tr>
            </thead>
            <tbody>
              {assets.data.map((a) => (
                <tr key={a.id} className="border-b border-border last:border-0">
                  <td className="px-3 py-2">
                    <span className="font-medium">{a.filename}</span>
                    {!a.alt_text && (
                      <span className="block text-xs text-warning">{t('growth.assets.noAlt')}</span>
                    )}
                  </td>
                  <td className="px-3 py-2">
                    <StatusBadge tone={a.rights_status === 'unknown' ? 'warning' : 'success'}>
                      {t(`growth.assets.rightsStatus.${a.rights_status}`)}
                    </StatusBadge>
                  </td>
                  <td className="px-3 py-2 text-xs">
                    {a.ugc_licence ? (
                      <>
                        <StatusBadge
                          tone={
                            a.ugc_licence.status === 'active'
                              ? 'success'
                              : a.ugc_licence.status === 'expiring'
                                ? 'warning'
                                : 'danger'
                          }
                        >
                          {t(`growth.assets.licenceStatus.${a.ugc_licence.status}`)}
                        </StatusBadge>
                        {a.ugc_licence.ends_on && (
                          <span className="block text-fg-muted">
                            {t('growth.assets.until', {
                              date: new Date(
                                `${a.ugc_licence.ends_on}T00:00:00`,
                              ).toLocaleDateString(i18n.language, { dateStyle: 'medium' }),
                              channels: a.ugc_licence.channels.join(', '),
                            })}
                          </span>
                        )}
                      </>
                    ) : (
                      '—'
                    )}
                  </td>
                  <td className="px-3 py-2 text-xs">
                    {t('growth.assets.inPosts', { count: a.used_in.content })}
                    {a.used_in.website_pages !== null && (
                      <span className="block">
                        {t('growth.assets.inPages', { count: a.used_in.website_pages })}
                      </span>
                    )}
                  </td>
                </tr>
              ))}
            </tbody>
          </table>
        </div>
      )}
    </div>
  )
}

function Activity({ brand }: { brand: string | null }) {
  const { t, i18n } = useTranslation()
  const { active } = useWorkspace()
  const [service, setService] = useState('')
  const activity = useGrowthActivity(active.id, service, brand)
  return (
    <div className="flex flex-col gap-3">
      <div className="w-56">
        <NativeSelect
          label={t('growth.activity.service')}
          value={service}
          onChange={(e) => setService(e.target.value)}
          options={[
            { value: '', label: t('growth.activity.all') },
            ...PLAN_SERVICES.map((s) => ({ value: s, label: t(`growth.services.${s}`) })),
          ]}
        />
      </div>
      {activity.isPending ? (
        <LoadingState />
      ) : (activity.data ?? []).length === 0 ? (
        <p className="text-sm text-fg-muted">{t('growth.activity.none')}</p>
      ) : (
        <ol className="flex flex-col gap-1 text-sm">
          {activity.data?.map((e) => (
            <li
              key={e.id}
              className="flex flex-wrap gap-x-2 border-b border-border py-1.5 last:border-0"
            >
              <span className="text-xs text-fg-muted tabular-nums">
                {new Date(e.at).toLocaleString(i18n.language, {
                  dateStyle: 'medium',
                  timeStyle: 'short',
                })}
              </span>
              <span className="text-xs text-fg-muted">
                {t(`growth.services.${e.service as 'website'}`)}
              </span>
              <span>{e.action.replace(/^[a-z_]+\./, '').replace(/_/g, ' ')}</span>
              {e.actor && <span className="text-fg-muted">· {e.actor}</span>}
            </li>
          ))}
        </ol>
      )}
    </div>
  )
}

function Usage() {
  const { t, i18n } = useTranslation()
  const { active } = useWorkspace()
  const [costDays, setCostDays] = useState<7 | 30 | 90>(30)
  const usage = useGrowthUsage(active.id)
  const costs = useGrowthCosts(
    active.id,
    costDays,
    usage.data?.costs !== null && usage.data !== undefined,
  )
  if (usage.isPending) return <LoadingState />
  if (!usage.data) return <FormAlert error={usage.error} />
  const u = usage.data
  const activeCosts = costs.data ?? null
  const money = (micros: number, currency: string) =>
    (micros / 1_000_000).toLocaleString(i18n.language, { style: 'currency', currency })
  return (
    <div className="grid gap-5 lg:grid-cols-2">
      <Card title={t('growth.usage.entitlements', { plan: u.plan })}>
        <ul className="flex flex-col gap-1 text-sm">
          {u.entitlements.map((e) => (
            <li key={e.key} className="flex justify-between gap-3">
              <span>{e.label}</span>
              <span className="text-fg-muted tabular-nums">
                {typeof e.limit === 'boolean'
                  ? e.limit
                    ? t('growth.usage.included')
                    : t('growth.usage.notIncluded')
                  : e.limit === null
                    ? t('growth.usage.unlimited')
                    : e.used !== null
                      ? `${e.used.toLocaleString(i18n.language)} / ${e.limit.toLocaleString(i18n.language)}`
                      : e.limit.toLocaleString(i18n.language)}
              </span>
            </li>
          ))}
        </ul>
      </Card>
      <Card title={t('growth.usage.costs')}>
        {u.costs === null ? (
          <p className="text-sm text-fg-muted">{t('growth.usage.billingOnly')}</p>
        ) : (
          <div className="flex flex-col gap-2 text-sm">
            <Notice tone="warning">{t('growth.usage.costsNote')}</Notice>
            <div className="w-44">
              <NativeSelect
                label={t('growth.usage.period')}
                value={String(costDays)}
                onChange={(e) => setCostDays(Number(e.target.value) as 7 | 30 | 90)}
                options={[7, 30, 90].map((d) => ({
                  value: String(d),
                  label: t('site.analytics.days', { days: d }),
                }))}
              />
            </div>
            {(activeCosts?.lines ?? u.costs.lines).length === 0 ? (
              <p className="text-fg-muted">{t('growth.usage.noCosts')}</p>
            ) : (
              <ul className="flex flex-col gap-1">
                {(activeCosts?.lines ?? u.costs.lines).map((l) => (
                  <li
                    key={`${l.service}-${l.provider}-${l.item}-${l.simulated}`}
                    className="flex justify-between gap-3"
                  >
                    <span>
                      {l.service} · {l.item} × {(l.quantity ?? 0).toLocaleString(i18n.language)}
                      {l.simulated && (
                        <span className="text-fg-muted"> · {t('growth.usage.simulated')}</span>
                      )}
                    </span>
                    <span className="tabular-nums">
                      {money(
                        l.total_micros ?? 0,
                        activeCosts?.currency ?? u.costs?.currency ?? 'USD',
                      )}
                    </span>
                  </li>
                ))}
              </ul>
            )}
            <p className="flex justify-between border-t border-border pt-2 font-medium">
              <span>
                {activeCosts
                  ? t('growth.usage.periodTotal', { days: costDays })
                  : t('growth.usage.total', { month: u.costs.month })}
              </span>
              <span className="tabular-nums">
                {money(
                  activeCosts?.total_micros ?? u.costs.total_micros,
                  activeCosts?.currency ?? u.costs.currency,
                )}
              </span>
            </p>
          </div>
        )}
      </Card>
    </div>
  )
}
