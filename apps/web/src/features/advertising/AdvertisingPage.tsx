import { useQuery, useQueryClient } from '@tanstack/react-query'
import { ChevronDown, Megaphone, ShieldAlert } from 'lucide-react'
import { useState, type FormEvent } from 'react'
import { useTranslation } from 'react-i18next'
import { Link, useNavigate } from 'react-router'
import { PageHeader } from '../../app/pages/PageHeader.tsx'
import { EmptyState } from '../../components/states/EmptyState.tsx'
import { ErrorState } from '../../components/states/ErrorState.tsx'
import { LoadingState } from '../../components/states/LoadingState.tsx'
import { Button } from '../../components/ui/Button.tsx'
import { Card } from '../../components/ui/Card.tsx'
import { FormAlert } from '../../components/ui/FormAlert.tsx'
import { Menu } from '../../components/ui/Menu.tsx'
import { NativeSelect } from '../../components/ui/NativeSelect.tsx'
import { Notice } from '../../components/ui/Notice.tsx'
import { StatusBadge } from '../../components/ui/StatusBadge.tsx'
import { Tabs } from '../../components/ui/Tabs.tsx'
import { Toolbar } from '../../components/ui/Toolbar.tsx'
import { TextField } from '../../components/ui/TextField.tsx'
import { DataTable, type StudioColumn } from '../../components/ui/DataTable.tsx'
import { api, ApiError, unwrap } from '../../lib/api.ts'
import { useDocumentTitle } from '../../lib/hooks/useDocumentTitle.ts'
import { useWorkspace } from '../workspaces/workspaceStore.ts'
import { AiAutonomyGauge } from './AiAutonomyGauge.tsx'

const TABS = ['accounts', 'providers', 'guardrails', 'fx', 'audit'] as const

type ProviderStatus =
  'available' | 'awaiting_credentials' | 'awaiting_approval' | 'temporarily_disabled'

function statusTone(status: ProviderStatus): 'success' | 'warning' | 'danger' | 'info' {
  switch (status) {
    case 'available':
      return 'success'
    case 'awaiting_approval':
      return 'warning'
    case 'temporarily_disabled':
      return 'danger'
    default:
      return 'info'
  }
}

/**
 * Advertising Management Suite foundation (/advertising).
 * Honest runtime UI: zero simulated advertiser accounts, fake metrics, or mock adapters.
 */
export function AdvertisingPage() {
  const { t } = useTranslation()
  useDocumentTitle(t('nav.modules.advertising.label'))
  const { active } = useWorkspace()
  const [tab, setTab] = useState<(typeof TABS)[number]>('accounts')
  const navigate = useNavigate()

  if (!active.features.includes('advertising')) {
    return (
      <div className="page-frame">
        <EmptyState
          icon={Megaphone}
          title={t('advertising.offTitle')}
          body={t('advertising.offBody')}
        />
      </div>
    )
  }

  return (
    <div className="page-frame">
      <PageHeader
        title={t('nav.modules.advertising.label')}
        description={t('advertising.description')}
        actions={
          <>
            <Menu
              label={t('advertising.moreTools')}
              trigger={
                <Button size="sm">
                  {t('advertising.moreTools')}
                  <ChevronDown aria-hidden className="size-3.5 text-fg-subtle" />
                </Button>
              }
              items={[
                { to: '/advertising/creatives', label: t('advertising.creatives.openButton') },
                { to: '/advertising/audiences', label: t('advertising.audiences.title') },
                { to: '/advertising/tracking', label: t('advertising.tracking.title') },
                { to: '/advertising/leads', label: t('advertising.leads.title') },
                { to: '/advertising/automation', label: t('advertising.automation.title') },
              ].map((item) => ({
                id: item.to,
                label: item.label,
                onSelect: () => void navigate(item.to),
              }))}
            />
            <Button asChild size="sm" variant="primary">
              <Link to="/advertising/builder">{t('advertising.builder.openButton')}</Link>
            </Button>
          </>
        }
      />
      <p className="mb-4 flex items-start gap-2 text-[13px] text-fg-muted">
        <ShieldAlert aria-hidden className="mt-0.5 size-4 shrink-0 text-fg-subtle" />
        {t('advertising.billingNotice')}
      </p>
      <Tabs
        label={t('nav.modules.advertising.label')}
        value={tab}
        onValueChange={(v) => setTab(v as (typeof TABS)[number])}
        tabs={TABS.map((k) => ({
          value: k,
          label: t(`advertising.tabs.${k}`),
          content:
            k !== tab ? null : k === 'providers' ? (
              <ProvidersTab />
            ) : k === 'accounts' ? (
              <AccountsTab />
            ) : k === 'guardrails' ? (
              <GuardrailsTab />
            ) : k === 'fx' ? (
              <FxRatesTab />
            ) : (
              <AuditTab />
            ),
        }))}
      />
    </div>
  )
}

function useProviders(workspaceId: string) {
  return useQuery({
    queryKey: ['advertising', workspaceId, 'providers'],
    queryFn: async () =>
      unwrap(
        await api.GET('/workspaces/{workspaceId}/advertising/providers', {
          params: { path: { workspaceId } },
        }),
      ).data,
  })
}

function ProvidersTab() {
  const { t } = useTranslation()
  const { active } = useWorkspace()
  const query = useProviders(active.id)

  if (query.isPending) return <LoadingState rows={4} />
  if (query.isError)
    return (
      <ErrorState
        compact
        requestId={query.error instanceof ApiError ? query.error.requestId : undefined}
        onRetry={() => void query.refetch()}
      />
    )

  // Customer view: is each network ready, and what happens next. Versions, keys and API notes live
  // in the platform admin's provider readiness page.
  return (
    <ul className="divide-y divide-border overflow-hidden rounded-card border border-border bg-surface">
      {query.data.map((p) => (
        <li key={p.key} className="flex flex-wrap items-center gap-x-4 gap-y-2 px-4 py-3.5">
          <div className="min-w-0 flex-1">
            <h2 className="text-[13px] font-semibold text-fg">{p.name}</h2>
            <p className="text-[13px] text-fg-muted">
              {t(`advertising.providers.next.${p.status}`)}
            </p>
          </div>
          <StatusBadge tone={statusTone(p.status)}>
            {t(`advertising.providers.status.${p.status}`)}
          </StatusBadge>
          <Button asChild size="sm" variant="ghost">
            <Link to={`/advertising/${p.key}`}>{t('advertising.providers.open')}</Link>
          </Button>
        </li>
      ))}
    </ul>
  )
}

function AccountsTab() {
  const { t } = useTranslation()
  const { active } = useWorkspace()
  const [connectError, setConnectError] = useState<unknown>(null)
  const [connecting, setConnecting] = useState<string | null>(null)
  const providers = useProviders(active.id)

  const query = useQuery({
    queryKey: ['advertising', active.id, 'accounts'],
    queryFn: async () =>
      unwrap(
        await api.GET('/workspaces/{workspaceId}/advertising/accounts', {
          params: { path: { workspaceId: active.id } },
        }),
      ).data,
  })

  async function handleConnect(provider: 'meta' | 'google' | 'tiktok' | 'linkedin') {
    setConnectError(null)
    setConnecting(provider)
    try {
      const res = unwrap(
        await api.POST('/workspaces/{workspaceId}/advertising/accounts/connect', {
          params: { path: { workspaceId: active.id } },
          body: { provider },
        }),
      )
      if (res.data.url) {
        window.location.assign(res.data.url)
      }
    } catch (err) {
      setConnectError(err)
    } finally {
      setConnecting(null)
    }
  }

  // A network can only be connected once it's set up and approved; say why instead of failing.
  const status = (provider: string) => providers.data?.find((p) => p.key === provider)?.status
  const connectButtons = (
    <>
      {(['meta', 'google', 'tiktok', 'linkedin'] as const).map((provider) => {
        const state = status(provider)
        return (
          <Button
            key={provider}
            size="sm"
            loading={connecting === provider}
            disabled={connecting !== null && connecting !== provider}
            unavailableReason={
              state && state !== 'available' ? t(`advertising.providers.next.${state}`) : undefined
            }
            onClick={() => void handleConnect(provider)}
          >
            {t(`advertising.accounts.connect.${provider}`)}
          </Button>
        )
      })}
    </>
  )

  return (
    <div className="flex flex-col gap-4">
      {connectError ? <FormAlert error={connectError} /> : null}
      {query.isPending ? (
        <LoadingState rows={3} />
      ) : query.isError ? (
        <ErrorState
          compact
          requestId={query.error instanceof ApiError ? query.error.requestId : undefined}
          onRetry={() => void query.refetch()}
        />
      ) : query.data.length === 0 ? (
        <EmptyState
          icon={Megaphone}
          title={t('advertising.accounts.emptyTitle')}
          body={t('advertising.accounts.emptyBody')}
          action={connectButtons}
        />
      ) : (
        <>
          <Toolbar label={t('advertising.accounts.connectTitle')}>{connectButtons}</Toolbar>
          <ul className="divide-y divide-border overflow-hidden rounded-card border border-border bg-surface">
            {query.data.map((a) => (
              <li key={a.id} className="flex flex-wrap items-center gap-x-4 gap-y-1 px-4 py-3">
                <div className="min-w-0 flex-1">
                  <h3 className="truncate text-[13px] font-semibold text-fg">{a.name}</h3>
                  <p className="text-xs text-fg-subtle">
                    {t(`advertising.networks.${a.provider}`, { defaultValue: a.provider })} ·{' '}
                    {a.external_account_id} · {a.currency} · {a.timezone}
                  </p>
                </div>
                <StatusBadge tone={a.status === 'active' ? 'success' : 'warning'}>
                  {t(`advertising.accounts.status.${a.status}`, { defaultValue: a.status })}
                </StatusBadge>
              </li>
            ))}
          </ul>
        </>
      )}
    </div>
  )
}

function GuardrailsTab() {
  const { t } = useTranslation()
  const { active } = useWorkspace()
  const qc = useQueryClient()
  const [scope, setScope] = useState<
    'organization' | 'workspace' | 'brand' | 'account' | 'campaign'
  >('workspace')
  const [currency, setCurrency] = useState('USD')
  const [maxDaily, setMaxDaily] = useState('')
  const [maxIncreasePct, setMaxIncreasePct] = useState('0')
  const [warningPct, setWarningPct] = useState('80')
  const [autonomyLevel, setAutonomyLevel] = useState('1')
  const [autoPause, setAutoPause] = useState(false)
  const [error, setError] = useState<unknown>(null)
  const [saved, setSaved] = useState(false)

  const query = useQuery({
    queryKey: ['advertising', active.id, 'guardrails'],
    queryFn: async () =>
      unwrap(
        await api.GET('/workspaces/{workspaceId}/advertising/guardrails', {
          params: { path: { workspaceId: active.id } },
        }),
      ).data,
  })

  async function onSubmit(e: FormEvent) {
    e.preventDefault()
    setError(null)
    setSaved(false)
    try {
      unwrap(
        await api.PUT('/workspaces/{workspaceId}/advertising/guardrails', {
          params: { path: { workspaceId: active.id } },
          body: {
            scope,
            scope_id: active.id,
            currency: currency.toUpperCase(),
            max_daily_spend_minor: maxDaily.trim() === '' ? null : Number.parseInt(maxDaily, 10),
            max_budget_increase_pct: Number.parseInt(maxIncreasePct || '0', 10),
            warning_threshold_pct: Number.parseInt(warningPct || '80', 10),
            auto_pause_enabled: autoPause,
            autonomy_level: Number.parseInt(autonomyLevel, 10),
          },
        }),
      )
      setSaved(true)
      await qc.invalidateQueries({ queryKey: ['advertising', active.id, 'guardrails'] })
      await qc.invalidateQueries({ queryKey: ['advertising', active.id, 'audit'] })
    } catch (err) {
      setError(err)
    }
  }

  return (
    <div className="space-y-4">
      <Notice tone="warning">{t('advertising.guardrails.aiHardBlockNotice')}</Notice>

      <Card className="p-5">
        <h2 className="mb-3 text-base font-semibold">{t('advertising.guardrails.formTitle')}</h2>
        <form onSubmit={(e) => void onSubmit(e)} className="grid gap-3 md:grid-cols-2">
          <NativeSelect
            label={t('advertising.guardrails.scope')}
            value={scope}
            onChange={(e) => setScope(e.target.value as typeof scope)}
            options={[
              { value: 'organization', label: 'organization' },
              { value: 'workspace', label: 'workspace' },
              { value: 'brand', label: 'brand' },
              { value: 'account', label: 'account' },
              { value: 'campaign', label: 'campaign' },
            ]}
          />
          <TextField
            label={t('advertising.guardrails.currency')}
            value={currency}
            maxLength={3}
            onChange={(e) => setCurrency(e.target.value.toUpperCase())}
          />
          <TextField
            label={t('advertising.guardrails.maxDailyMinor')}
            value={maxDaily}
            inputMode="numeric"
            onChange={(e) => setMaxDaily(e.target.value)}
          />
          <TextField
            label={t('advertising.guardrails.maxIncreasePct')}
            value={maxIncreasePct}
            inputMode="numeric"
            onChange={(e) => setMaxIncreasePct(e.target.value)}
          />
          <TextField
            label={t('advertising.guardrails.warningPct')}
            value={warningPct}
            inputMode="numeric"
            onChange={(e) => setWarningPct(e.target.value)}
          />
          <div className="md:col-span-2">
            <AiAutonomyGauge
              value={Number.parseInt(autonomyLevel, 10) || 1}
              onChange={(lvl) => setAutonomyLevel(String(lvl))}
            />
          </div>
          <label className="flex items-center gap-2 text-sm md:col-span-2">
            <input
              type="checkbox"
              className="size-4 accent-(--accent)"
              checked={autoPause}
              onChange={(e) => setAutoPause(e.target.checked)}
            />
            {t('advertising.guardrails.autoPause')}
          </label>
          <div className="md:col-span-2">
            <Button type="submit" variant="primary">
              {t('advertising.guardrails.save')}
            </Button>
          </div>
          {error ? (
            <div className="md:col-span-2">
              <FormAlert error={error} />
            </div>
          ) : null}
          {saved ? (
            <div className="md:col-span-2">
              <Notice tone="success">{t('advertising.guardrails.saved')}</Notice>
            </div>
          ) : null}
        </form>
      </Card>

      {query.isPending ? (
        <LoadingState />
      ) : query.isError ? (
        <FormAlert error={query.error} />
      ) : (
        <Card className="p-5">
          <h3 className="mb-3 text-sm font-semibold">{t('advertising.guardrails.currentTitle')}</h3>
          <div className="space-y-2 text-sm">
            {query.data.map((policy) => (
              <div
                key={`${policy.scope}:${policy.scope_id}`}
                className="flex flex-wrap items-center justify-between gap-2 rounded-control border border-border px-3 py-2"
              >
                <span>
                  {policy.scope} · {policy.currency}
                </span>
                <StatusBadge tone={policy.autonomy_level === 1 ? 'success' : 'warning'}>
                  {t('advertising.guardrails.levelBadge', { level: policy.autonomy_level })}
                </StatusBadge>
              </div>
            ))}
          </div>
        </Card>
      )}
    </div>
  )
}

interface FxRateRow {
  base_currency: string
  quote_currency: string
  rate_decimal: string
  source: string
  as_of_at: string
}

const renderFxPair = (r: FxRateRow) => (
  <span className="font-mono text-xs font-medium">
    {r.base_currency}/{r.quote_currency}
  </span>
)
const renderFxRate = (r: FxRateRow) => (
  <span className="tabular font-mono text-xs">{r.rate_decimal}</span>
)
const renderFxAsOf = (r: FxRateRow) => (
  <span className="font-mono text-xs text-fg-muted">{new Date(r.as_of_at).toLocaleString()}</span>
)

function FxRatesTab() {
  const { t } = useTranslation()
  const { active } = useWorkspace()
  const query = useQuery({
    queryKey: ['advertising', active.id, 'fx'],
    queryFn: async () =>
      unwrap(
        await api.GET('/workspaces/{workspaceId}/advertising/fx-rates', {
          params: { path: { workspaceId: active.id } },
        }),
      ).data,
  })

  if (query.isPending) return <LoadingState />
  if (query.isError) return <FormAlert error={query.error} />
  if (query.data.length === 0) {
    return (
      <EmptyState
        icon={Megaphone}
        title={t('advertising.fx.emptyTitle')}
        body={t('advertising.fx.emptyBody')}
      />
    )
  }

  const columns: StudioColumn<FxRateRow>[] = [
    {
      id: 'pair',
      header: t('advertising.fx.pair'),
      accessorFn: (r) => `${r.base_currency}/${r.quote_currency}`,
      cell: renderFxPair,
    },
    {
      id: 'rate',
      header: t('advertising.fx.rate'),
      accessorFn: (r) => r.rate_decimal,
      cell: renderFxRate,
    },
    {
      id: 'source',
      header: t('advertising.fx.source'),
      accessorFn: (r) => r.source,
    },
    {
      id: 'asOf',
      header: t('advertising.fx.asOf'),
      accessorFn: (r) => r.as_of_at,
      cell: renderFxAsOf,
    },
  ]

  return <DataTable data={query.data} columns={columns} caption={t('advertising.tabs.fx')} />
}

function AuditTab() {
  const { t } = useTranslation()
  const { active } = useWorkspace()
  const query = useQuery({
    queryKey: ['advertising', active.id, 'audit'],
    queryFn: async () =>
      unwrap(
        await api.GET('/workspaces/{workspaceId}/advertising/audit-logs', {
          params: { path: { workspaceId: active.id } },
        }),
      ).data,
  })

  if (query.isPending) return <LoadingState />
  if (query.isError) return <FormAlert error={query.error} />
  if (query.data.length === 0) {
    return (
      <EmptyState
        icon={Megaphone}
        title={t('advertising.audit.emptyTitle')}
        body={t('advertising.audit.emptyBody')}
      />
    )
  }

  return (
    <Card className="p-5">
      <ul className="divide-y divide-border text-sm">
        {query.data.map((log) => (
          <li key={log.id} className="flex flex-wrap items-center justify-between gap-2 py-2.5">
            <div>
              <span className="font-mono text-xs">{log.action}</span>
              {log.actor_name ? (
                <span className="ml-2 text-xs text-fg-muted">{log.actor_name}</span>
              ) : null}
            </div>
            <span className="text-xs text-fg-muted">
              {new Date(log.occurred_at).toLocaleString()}
            </span>
          </li>
        ))}
      </ul>
    </Card>
  )
}
