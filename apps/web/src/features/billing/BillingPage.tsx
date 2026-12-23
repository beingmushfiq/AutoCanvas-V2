import { CreditCard, ExternalLink, Receipt } from 'lucide-react'
import { useEffect, useState } from 'react'
import { useTranslation } from 'react-i18next'
import { useNavigate, useSearchParams } from 'react-router'
import { PageHeader } from '../../app/pages/PageHeader.tsx'
import { EmptyState } from '../../components/states/EmptyState.tsx'
import { LoadingState } from '../../components/states/LoadingState.tsx'
import { Button } from '../../components/ui/Button.tsx'
import { Card } from '../../components/ui/Card.tsx'
import { Dialog } from '../../components/ui/Dialog.tsx'
import { FormAlert } from '../../components/ui/FormAlert.tsx'
import { Notice } from '../../components/ui/Notice.tsx'
import { StatusBadge } from '../../components/ui/StatusBadge.tsx'
import { Tabs } from '../../components/ui/Tabs.tsx'
import { api, unwrap } from '../../lib/api.ts'
import { cn } from '../../lib/cn.ts'
import { useDocumentTitle } from '../../lib/hooks/useDocumentTitle.ts'
import { useWorkspace } from '../workspaces/workspaceStore.ts'
import {
  goTo,
  money,
  useBillingAction,
  useBillingOverview,
  useInvoices,
  usePlans,
  type BillingOverview,
} from './billingApi.ts'

const statusTone = {
  incomplete: 'pending',
  trialing: 'info',
  active: 'success',
  past_due: 'warning',
  grace_period: 'warning',
  suspended: 'danger',
  cancelled: 'info',
  expired: 'info',
} as const

/** Plans, limits, credits and invoices (BILLING.md). */
export function BillingPage() {
  const { t } = useTranslation()
  useDocumentTitle(t('billing.title'))
  const { active } = useWorkspace()
  const [params, setParams] = useSearchParams()
  const checkout = params.get('checkout')
  const [waiting, setWaiting] = useState(checkout === 'done')
  const overview = useBillingOverview(active.id, waiting ? 2000 : false)
  const tab = ['overview', 'plans', 'invoices'].includes(params.get('tab') ?? '')
    ? (params.get('tab') as string)
    : 'overview'
  const setTab = (v: string) => setParams(v === 'overview' ? {} : { tab: v }, { replace: true })

  // After returning from checkout, keep checking for the gateway's confirmation for a while.
  useEffect(() => {
    if (!waiting) return
    const timer = window.setTimeout(() => setWaiting(false), 30_000)
    return () => window.clearTimeout(timer)
  }, [waiting])

  if (overview.isPending) return <LoadingState />
  if (!overview.data) return <FormAlert error={overview.error} />
  const data = overview.data

  return (
    <div className="page-frame">
      <PageHeader title={t('billing.title')} description={t('billing.description')} />
      <div className="mb-4 flex flex-col gap-2 empty:hidden">
        {checkout === 'done' && <Notice tone="success">{t('billing.checkoutDone')}</Notice>}
        {checkout === 'cancelled' && <Notice>{t('billing.checkoutCancelled')}</Notice>}
        {checkout === 'failed' && <Notice tone="warning">{t('billing.checkoutFailed')}</Notice>}
        {data.managed_by && (
          <Notice>{t('billing.managedBy', { name: data.managed_by.name })}</Notice>
        )}
      </div>
      <Tabs
        label={t('billing.title')}
        value={tab}
        onValueChange={setTab}
        tabs={[
          {
            value: 'overview',
            label: t('billing.tabs.overview'),
            content:
              tab === 'overview' ? (
                <Overview data={data} onChangePlan={() => setTab('plans')} />
              ) : null,
          },
          ...(data.managed_by
            ? []
            : [
                {
                  value: 'plans',
                  label: t('billing.tabs.plans'),
                  content: tab === 'plans' ? <Plans data={data} /> : null,
                },
              ]),
          ...(data.can_manage
            ? [
                {
                  value: 'invoices',
                  label: t('billing.tabs.invoices'),
                  content: tab === 'invoices' ? <Invoices /> : null,
                },
              ]
            : []),
        ]}
      />
    </div>
  )
}

function Overview({ data, onChangePlan }: { data: BillingOverview; onChangePlan: () => void }) {
  const { t, i18n } = useTranslation()
  const { active } = useWorkspace()
  const navigate = useNavigate()
  const action = useBillingAction(active.id)
  const plans = usePlans(active.id)
  const [confirmCancel, setConfirmCancel] = useState(false)
  const sub = data.subscription
  const live =
    sub !== null && ['trialing', 'active', 'past_due', 'grace_period'].includes(sub.status)
  const date = (iso: string | null) =>
    iso ? new Date(iso).toLocaleDateString(i18n.language, { dateStyle: 'long' }) : ''
  const path = { params: { path: { workspaceId: active.id } } }
  const currency = plans.data?.currency ?? 'USD'

  return (
    <div className="grid gap-5 lg:grid-cols-[minmax(0,1fr)_20rem]">
      <div className="flex flex-col gap-5">
        <Card title={t('billing.currentPlan')}>
          <div className="flex flex-col gap-3">
            <div className="flex flex-wrap items-center gap-3">
              <span className="text-xl font-semibold capitalize">{data.plan.name}</span>
              {sub && (
                <StatusBadge tone={statusTone[sub.status]}>
                  {t(`billing.status.${sub.status}`)}
                </StatusBadge>
              )}
            </div>
            {sub &&
              live &&
              !sub.cancel_at_period_end &&
              sub.current_period_end &&
              sub.status !== 'grace_period' && (
                <p className="text-sm text-fg-muted">
                  {sub.auto_renew === false
                    ? t('billing.prepaidNotice', {
                        gateway: sub.gateway,
                        currency: sub.currency ?? 'BDT',
                        date: date(sub.current_period_end),
                      })
                    : t('billing.renews', {
                        date: date(sub.current_period_end),
                        interval: t(`billing.interval.${sub.interval}`),
                      })}
                </p>
              )}
            {sub?.cancel_at_period_end && live && (
              <Notice>{t('billing.endsOn', { date: date(sub.current_period_end) })}</Notice>
            )}
            {sub?.status === 'grace_period' && (
              <Notice tone="warning">
                {t('billing.grace', { date: date(sub.grace_ends_at) })}
              </Notice>
            )}
            {sub?.status === 'suspended' && (
              <Notice tone="warning">{t('billing.suspended')}</Notice>
            )}
            {data.can_manage && (
              <div className="flex flex-wrap gap-2">
                <Button variant="primary" size="sm" onClick={onChangePlan}>
                  {live ? t('billing.changePlan') : t('billing.seePlans')}
                </Button>
                {live && sub.auto_renew === false && (
                  <Button
                    loading={action.isPending}
                    onClick={() =>
                      action.mutate(async () =>
                        goTo(
                          unwrap(
                            await api.POST('/workspaces/{workspaceId}/billing/subscription/renew', {
                              ...path,
                              body: {},
                            }),
                          ).data.url,
                          navigate,
                        ),
                      )
                    }
                  >
                    {t('billing.renewNow')}
                  </Button>
                )}
                {live && !sub.cancel_at_period_end && (
                  <Button variant="ghost" size="sm" onClick={() => setConfirmCancel(true)}>
                    {t('billing.cancel')}
                  </Button>
                )}
                {live && sub.cancel_at_period_end && (
                  <Button
                    loading={action.isPending}
                    onClick={() =>
                      action.mutate(async () =>
                        unwrap(
                          await api.POST(
                            '/workspaces/{workspaceId}/billing/subscription/resume',
                            path,
                          ),
                        ),
                      )
                    }
                  >
                    {t('billing.resume')}
                  </Button>
                )}
                {sub && !data.gateway.simulated && (
                  <Button
                    icon={<ExternalLink aria-hidden className="size-4" />}
                    onClick={() =>
                      action.mutate(async () =>
                        goTo(
                          unwrap(await api.POST('/workspaces/{workspaceId}/billing/portal', path))
                            .data.url,
                          navigate,
                        ),
                      )
                    }
                  >
                    {t('billing.portal')}
                  </Button>
                )}
              </div>
            )}
            <FormAlert error={action.error} />
          </div>
        </Card>

        <Card title={t('billing.limits')}>
          <ul className="-my-2.5 flex flex-col divide-y divide-border">
            {data.entitlements.map((e) => (
              <LimitRow key={e.key} label={e.label} limit={e.limit} used={e.used} unit={e.key} />
            ))}
          </ul>
        </Card>

        {data.can_manage && data.gateway.simulated && live && (
          <Card title={t('billing.testControls')}>
            <p className="mb-3 text-sm text-fg-muted">{t('billing.testControlsNote')}</p>
            <div className="flex flex-wrap gap-2">
              <Button
                size="sm"
                onClick={() =>
                  action.mutate(async () =>
                    unwrap(
                      await api.POST('/workspaces/{workspaceId}/billing/simulated/renew', {
                        ...path,
                        body: { outcome: 'paid' },
                      }),
                    ),
                  )
                }
              >
                {t('billing.simulatePaid')}
              </Button>
              <Button
                size="sm"
                onClick={() =>
                  action.mutate(async () =>
                    unwrap(
                      await api.POST('/workspaces/{workspaceId}/billing/simulated/renew', {
                        ...path,
                        body: { outcome: 'failed' },
                      }),
                    ),
                  )
                }
              >
                {t('billing.simulateFailed')}
              </Button>
            </div>
          </Card>
        )}
      </div>

      <Card title={t('billing.credits')}>
        <div className="flex flex-col gap-3">
          <p>
            <span className="text-[28px] leading-none font-semibold tabular-nums">
              {data.credits.balance.toLocaleString(i18n.language)}
            </span>{' '}
            <span className="text-sm text-fg-muted">{t('billing.creditsAvailable')}</span>
          </p>
          <dl className="grid grid-cols-[1fr_auto] gap-x-3 gap-y-1 text-sm">
            <dt className="text-fg-muted">{t('billing.allowanceLeft')}</dt>
            <dd className="text-end tabular-nums">
              {t('billing.ofAllowance', {
                left: data.credits.allowance_left.toLocaleString(i18n.language),
                total: data.credits.monthly_allowance.toLocaleString(i18n.language),
              })}
            </dd>
            <dt className="text-fg-muted">{t('billing.purchased')}</dt>
            <dd className="text-end tabular-nums">
              {data.credits.purchased.toLocaleString(i18n.language)}
            </dd>
          </dl>
          <p className="text-xs text-fg-muted">{t('billing.creditOrder')}</p>
          {data.can_manage && (plans.data?.credit_packs.length ?? 0) > 0 && (
            <div className="flex flex-col gap-2 border-t border-border pt-3">
              <p className="text-sm font-medium">{t('billing.buyCredits')}</p>
              {plans.data?.credit_packs.map((p) => (
                <Button
                  key={p.key}
                  size="sm"
                  icon={<CreditCard aria-hidden className="size-4" />}
                  onClick={() =>
                    action.mutate(async () =>
                      goTo(
                        unwrap(
                          await api.POST('/workspaces/{workspaceId}/billing/credits/checkout', {
                            ...path,
                            body: { pack: p.key },
                          }),
                        ).data.url,
                        navigate,
                      ),
                    )
                  }
                >
                  {t('billing.buyPack', {
                    name: p.name,
                    price: money(p.price, currency, i18n.language),
                  })}
                </Button>
              ))}
            </div>
          )}
        </div>
      </Card>

      <Dialog
        open={confirmCancel}
        onOpenChange={setConfirmCancel}
        title={t('billing.cancelTitle')}
        description={t('billing.cancelBody', { date: date(sub?.current_period_end ?? null) })}
        footer={
          <>
            <Button variant="ghost" onClick={() => setConfirmCancel(false)}>
              {t('billing.keepPlan')}
            </Button>
            <Button
              variant="danger"
              loading={action.isPending}
              onClick={() =>
                action.mutate(
                  async () =>
                    unwrap(
                      await api.POST('/workspaces/{workspaceId}/billing/subscription/cancel', path),
                    ),
                  { onSuccess: () => setConfirmCancel(false) },
                )
              }
            >
              {t('billing.cancel')}
            </Button>
          </>
        }
      />
    </div>
  )
}

function LimitRow({
  label,
  limit,
  used,
  unit,
}: {
  label: string
  limit: number | boolean | null
  used: number | null
  unit: string
}) {
  const { t, i18n } = useTranslation()
  const n = (v: number) => v.toLocaleString(i18n.language)
  // A zero limit means the plan doesn't include the feature: say so, not "0 of 0 · limit reached".
  const notOnPlan = limit === 0 || limit === false
  let value: string
  if (notOnPlan) value = t('billing.notOnPlan')
  else if (limit === true) value = t('billing.included')
  else if (limit === null)
    value = used === null ? t('billing.unlimited') : t('billing.usedUnlimited', { used: n(used) })
  // History lengths (analytics, ad reporting) are a number of days, not something you use up.
  else if (unit.endsWith('_history_days')) value = t('billing.days', { count: limit })
  else if (used === null) value = n(limit)
  else value = t('billing.usedOf', { used: n(used), limit: n(limit) })
  const isDays = unit.endsWith('_history_days')
  const ratio =
    typeof limit === 'number' && used !== null && limit > 0 && !isDays
      ? Math.min(1, used / limit)
      : null
  const full = typeof limit === 'number' && limit > 0 && used !== null && used >= limit && !isDays

  return (
    <li className="grid grid-cols-[minmax(0,1fr)_auto] items-center gap-x-4 py-2.5 text-[13px] sm:grid-cols-[minmax(0,1fr)_8rem_10rem]">
      <span className={notOnPlan ? 'text-fg-subtle' : 'text-fg'}>{label}</span>
      <span aria-hidden className="hidden sm:block">
        {ratio !== null && (
          <span className="block h-1 overflow-hidden rounded-full bg-surface-muted">
            <span
              className={cn('block h-full rounded-full', full ? 'bg-warning' : 'bg-fg-muted')}
              style={{ width: `${Math.max(ratio * 100, used ? 3 : 0)}%` }}
            />
          </span>
        )}
      </span>
      <span
        className={cn(
          'text-end tabular-nums',
          full ? 'font-medium text-warning' : notOnPlan ? 'text-fg-subtle' : 'text-fg-muted',
        )}
      >
        {value}
        {full && <span className="ms-1">· {t('billing.limitReached')}</span>}
      </span>
    </li>
  )
}

function Plans({ data }: { data: BillingOverview }) {
  const { t, i18n } = useTranslation()
  const { active } = useWorkspace()
  const navigate = useNavigate()
  const plans = usePlans(active.id)
  const action = useBillingAction(active.id)
  const [interval, setInterval] = useState<'month' | 'year'>(data.subscription?.interval ?? 'month')
  const [currency, setCurrency] = useState<'USD' | 'BDT'>('USD')
  const [gatewayKey, setGatewayKey] = useState<string>('')
  const sub = data.subscription
  const live =
    sub !== null && ['trialing', 'active', 'past_due', 'grace_period'].includes(sub.status)
  const path = { params: { path: { workspaceId: active.id } } }
  if (plans.isPending) return <LoadingState />
  const list = plans.data?.plans ?? []
  const gateways = (plans.data?.gateways ?? []).filter((g) => g.currencies.includes(currency))
  const selectedGateway =
    gateways.find((g) => g.key === gatewayKey && g.enabled)?.key ??
    gateways.find((g) => g.enabled)?.key
  const label = (key: string) => plans.data?.labels.find((l) => l.key === key)?.label ?? key
  const shown = [
    'seats',
    'brands',
    'social_accounts',
    'posts_per_month',
    'monthly_ai_credits',
    'active_workflows',
    'ad_accounts',
    'active_ad_campaigns',
    'client_workspaces',
  ]

  const choose = (planKey: string) =>
    live && sub.auto_renew !== false
      ? action.mutate(async () =>
          unwrap(
            await api.POST('/workspaces/{workspaceId}/billing/subscription/change', {
              ...path,
              body: { plan: planKey, interval },
            }),
          ),
        )
      : action.mutate(async () =>
          goTo(
            unwrap(
              await api.POST('/workspaces/{workspaceId}/billing/checkout', {
                ...path,
                body: {
                  plan: planKey,
                  interval,
                  currency,
                  ...(selectedGateway
                    ? { gateway: selectedGateway as 'stripe' | 'bkash' | 'nagad' | 'simulated' }
                    : {}),
                },
              }),
            ).data.url,
            navigate,
          ),
        )

  return (
    <div className="flex flex-col gap-4">
      <div className="flex flex-wrap items-center justify-between gap-3">
        <div className="flex flex-wrap items-center gap-3">
          <fieldset className="inline-flex rounded-control border border-border p-0.5">
            <legend className="sr-only">{t('billing.billingInterval')}</legend>
            {(['month', 'year'] as const).map((v) => (
              <label
                key={v}
                className={cn(
                  'cursor-pointer rounded-[calc(var(--radius-control)-2px)] px-3 py-1.5 text-sm has-focus-visible:outline-2',
                  interval === v ? 'bg-accent text-accent-contrast' : 'text-fg-muted',
                )}
              >
                <input
                  type="radio"
                  name="interval"
                  value={v}
                  checked={interval === v}
                  onChange={() => setInterval(v)}
                  className="sr-only"
                />
                {t(`billing.intervalChoice.${v}`)}
              </label>
            ))}
          </fieldset>
          <fieldset className="inline-flex rounded-control border border-border p-0.5">
            <legend className="sr-only">{t('billing.currencyLabel')}</legend>
            {(['USD', 'BDT'] as const).map((c) => (
              <label
                key={c}
                className={cn(
                  'cursor-pointer rounded-[calc(var(--radius-control)-2px)] px-3 py-1.5 text-sm has-focus-visible:outline-2',
                  currency === c ? 'bg-accent text-accent-contrast' : 'text-fg-muted',
                )}
              >
                <input
                  type="radio"
                  name="currency"
                  value={c}
                  checked={currency === c}
                  onChange={() => {
                    setCurrency(c)
                    setGatewayKey('')
                  }}
                  className="sr-only"
                />
                {c}
              </label>
            ))}
          </fieldset>
        </div>
        {list.some((p) => p.placeholder) && (
          <p className="text-xs text-fg-muted">{t('billing.placeholderPrices')}</p>
        )}
      </div>
      {gateways.length > 0 && (
        <div className="flex flex-wrap items-center gap-2 text-sm">
          <span className="text-fg-muted">{t('billing.paymentMethod')}:</span>
          {gateways.map((g) => (
            <button
              key={g.key}
              type="button"
              disabled={!g.enabled}
              title={g.reason ?? undefined}
              onClick={() => setGatewayKey(g.key)}
              className={cn(
                'rounded-control border px-3 py-1 text-xs font-medium',
                !g.enabled
                  ? 'cursor-not-allowed border-border text-fg-muted opacity-60'
                  : selectedGateway === g.key
                    ? 'border-accent bg-accent/10 text-accent'
                    : 'border-border hover:bg-surface-muted',
              )}
            >
              {g.label}
              {!g.recurring ? ` · ${t('billing.prepaid')}` : ''}
              {!g.enabled ? ` (${t('billing.notConfigured')})` : ''}
            </button>
          ))}
        </div>
      )}
      {data.gateway.simulated && data.can_manage && (
        <Notice>{t('billing.simulatedGateway')}</Notice>
      )}
      <FormAlert error={action.error} />
      <div className="grid gap-3 sm:grid-cols-2 xl:grid-cols-4">
        {list.map((p) => {
          const price = currency === 'BDT' ? (p.prices_bdt?.[interval] ?? 0) : p.prices[interval]
          const current = live ? sub.plan_key === p.key && sub.interval === interval : p.current
          return (
            <section
              key={p.key}
              aria-labelledby={`plan-${p.key}`}
              className={cn(
                'flex flex-col gap-3 rounded-card border bg-surface p-4',
                current ? 'border-accent' : 'border-border',
              )}
            >
              <div>
                <h2 id={`plan-${p.key}`} className="font-semibold">
                  {p.name}
                </h2>
                <p className="text-sm text-fg-muted">{p.description}</p>
              </div>
              <p>
                <span className="text-2xl font-semibold tabular-nums">
                  {money(price, currency, i18n.language)}
                </span>
                <span className="text-sm text-fg-muted"> / {t(`billing.per.${interval}`)}</span>
                {p.placeholder && price > 0 && (
                  <span className="ms-2 rounded-full bg-surface-muted px-2 py-0.5 text-xs text-fg-muted">
                    {t('billing.placeholder')}
                  </span>
                )}
              </p>
              <ul className="flex flex-1 flex-col gap-1 text-sm">
                {shown
                  .filter((k) => k !== 'client_workspaces' || Number(p.entitlements[k]) > 0)
                  .map((k) => (
                    <li key={k}>
                      <span className="tabular-nums font-medium">
                        {p.entitlements[k] === null
                          ? t('billing.unlimited')
                          : Number(p.entitlements[k]).toLocaleString(i18n.language)}
                      </span>{' '}
                      <span className="text-fg-muted">{label(k)}</span>
                    </li>
                  ))}
                {p.entitlements.ad_ai_optimization === true && (
                  <li className="font-medium">{label('ad_ai_optimization')}</li>
                )}
                {p.entitlements.white_label === true && (
                  <li className="font-medium">{label('white_label')}</li>
                )}
              </ul>
              {current ? (
                <Button disabled>{t('billing.current')}</Button>
              ) : price === 0 ? (
                <p className="text-xs text-fg-muted">{live ? t('billing.freeByCancelling') : ''}</p>
              ) : (
                <Button
                  variant="primary"
                  loading={action.isPending}
                  unavailableReason={data.can_manage ? undefined : t('billing.ownersOnly')}
                  onClick={() => choose(p.key)}
                >
                  {live
                    ? t('billing.switchTo', { name: p.name })
                    : t('billing.choose', { name: p.name })}
                </Button>
              )}
            </section>
          )
        })}
      </div>
    </div>
  )
}

function Invoices() {
  const { t, i18n } = useTranslation()
  const { active } = useWorkspace()
  const invoices = useInvoices(active.id, true)
  if (invoices.isPending) return <LoadingState />
  if ((invoices.data ?? []).length === 0)
    return (
      <EmptyState
        icon={Receipt}
        title={t('billing.noInvoicesTitle')}
        body={t('billing.noInvoicesBody')}
      />
    )

  return (
    <div className="overflow-x-auto rounded-card border border-border bg-surface">
      <table className="w-full text-sm">
        <caption className="sr-only">{t('billing.tabs.invoices')}</caption>
        <thead className="text-start text-xs text-fg-muted">
          <tr className="border-b border-border">
            <th scope="col" className="px-4 py-2 text-start font-medium">
              {t('billing.invoice.date')}
            </th>
            <th scope="col" className="px-4 py-2 text-start font-medium">
              {t('billing.invoice.description')}
            </th>
            <th scope="col" className="px-4 py-2 text-end font-medium">
              {t('billing.invoice.amount')}
            </th>
            <th scope="col" className="px-4 py-2 text-start font-medium">
              {t('billing.invoice.status')}
            </th>
          </tr>
        </thead>
        <tbody>
          {invoices.data?.map((inv) => (
            <tr key={inv.id} className="border-b border-border last:border-0">
              <td className="px-4 py-2 whitespace-nowrap">
                {new Date(inv.issued_at).toLocaleDateString(i18n.language, { dateStyle: 'medium' })}
              </td>
              <td className="px-4 py-2">
                {inv.hosted_url ? (
                  <a
                    href={inv.hosted_url}
                    target="_blank"
                    rel="noreferrer"
                    className="text-accent underline-offset-2 hover:underline"
                  >
                    {inv.number ?? inv.description}
                  </a>
                ) : (
                  <span>{inv.number}</span>
                )}
                {inv.description && (
                  <span className="block text-xs text-fg-muted">{inv.description}</span>
                )}
              </td>
              <td className="px-4 py-2 text-end tabular-nums">
                {money(inv.amount_due, inv.currency, i18n.language)}
              </td>
              <td className="px-4 py-2">
                <StatusBadge
                  tone={
                    inv.status === 'paid' ? 'success' : inv.status === 'open' ? 'warning' : 'info'
                  }
                >
                  {t(`billing.invoice.statuses.${inv.status}`)}
                </StatusBadge>
              </td>
            </tr>
          ))}
        </tbody>
      </table>
    </div>
  )
}
