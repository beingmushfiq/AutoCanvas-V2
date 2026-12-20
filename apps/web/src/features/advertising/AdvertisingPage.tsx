import { useQuery, useQueryClient } from '@tanstack/react-query'
import { ExternalLink, Megaphone, ShieldAlert } from 'lucide-react'
import { useState, type FormEvent } from 'react'
import { useTranslation } from 'react-i18next'
import { Link } from 'react-router'
import { PageHeader } from '../../app/pages/PageHeader.tsx'
import { EmptyState } from '../../components/states/EmptyState.tsx'
import { LoadingState } from '../../components/states/LoadingState.tsx'
import { Button } from '../../components/ui/Button.tsx'
import { Card } from '../../components/ui/Card.tsx'
import { FormAlert } from '../../components/ui/FormAlert.tsx'
import { NativeSelect } from '../../components/ui/NativeSelect.tsx'
import { Notice } from '../../components/ui/Notice.tsx'
import { StatusBadge } from '../../components/ui/StatusBadge.tsx'
import { Tabs } from '../../components/ui/Tabs.tsx'
import { TextField } from '../../components/ui/TextField.tsx'
import { api, unwrap } from '../../lib/api.ts'
import { useDocumentTitle } from '../../lib/hooks/useDocumentTitle.ts'
import { useWorkspace } from '../workspaces/workspaceStore.ts'

const TABS = ['providers', 'accounts', 'guardrails', 'fx', 'audit'] as const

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
  const [tab, setTab] = useState<(typeof TABS)[number]>('providers')

  if (!active.features.includes('advertising')) {
    return (
      <div className="mx-auto w-full max-w-6xl px-4 py-6 md:px-8 md:py-8">
        <EmptyState
          icon={Megaphone}
          title={t('advertising.offTitle')}
          body={t('advertising.offBody')}
        />
      </div>
    )
  }

  return (
    <div className="mx-auto w-full max-w-6xl px-4 py-6 md:px-8 md:py-8">
      <PageHeader
        title={t('nav.modules.advertising.label')}
        description={t('advertising.description')}
        actions={
          <div className="flex flex-wrap gap-2">
            <Link
              to="/advertising/builder"
              className="inline-flex items-center rounded-control border border-border bg-surface px-3 py-1.5 text-sm font-medium hover:bg-surface-muted"
            >
              {t('advertising.builder.openButton')}
            </Link>
            <Link
              to="/advertising/creatives"
              className="inline-flex items-center rounded-control border border-border bg-surface px-3 py-1.5 text-sm font-medium hover:bg-surface-muted"
            >
              {t('advertising.creatives.openButton')}
            </Link>
            <Link
              to="/advertising/audiences"
              className="inline-flex items-center rounded-control border border-border bg-surface px-3 py-1.5 text-sm font-medium hover:bg-surface-muted"
            >
              {t('advertising.audiences.title')}
            </Link>
            <Link
              to="/advertising/tracking"
              className="inline-flex items-center rounded-control border border-border bg-surface px-3 py-1.5 text-sm font-medium hover:bg-surface-muted"
            >
              {t('advertising.tracking.title')}
            </Link>
            <Link
              to="/advertising/leads"
              className="inline-flex items-center rounded-control border border-border bg-surface px-3 py-1.5 text-sm font-medium hover:bg-surface-muted"
            >
              {t('advertising.leads.title')}
            </Link>
            <Link
              to="/advertising/automation"
              className="inline-flex items-center rounded-control border border-border bg-surface px-3 py-1.5 text-sm font-medium hover:bg-surface-muted"
            >
              {t('advertising.automation.title')}
            </Link>
          </div>
        }
      />
      <div className="mb-4">
        <Notice tone="info">
          <div className="flex items-start gap-2">
            <ShieldAlert aria-hidden className="mt-0.5 size-4 shrink-0" />
            <span>{t('advertising.billingNotice')}</span>
          </div>
        </Notice>
      </div>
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

function ProvidersTab() {
  const { t } = useTranslation()
  const { active } = useWorkspace()
  const query = useQuery({
    queryKey: ['advertising', active.id, 'providers'],
    queryFn: async () =>
      unwrap(
        await api.GET('/workspaces/{workspaceId}/advertising/providers', {
          params: { path: { workspaceId: active.id } },
        }),
      ).data,
  })

  if (query.isPending) return <LoadingState />
  if (query.isError) return <FormAlert error={query.error} />

  return (
    <div className="grid gap-4 md:grid-cols-2">
      {query.data.map((p) => (
        <Card key={p.key} className="flex flex-col gap-3 p-5">
          <div className="flex items-start justify-between gap-3">
            <div>
              <h2 className="text-base font-semibold">{p.name}</h2>
              <p className="text-xs text-fg-muted">
                {t('advertising.providers.version')}: {p.api_version}
              </p>
            </div>
            <StatusBadge tone={statusTone(p.status)}>
              {t(`advertising.providers.status.${p.status}`)}
            </StatusBadge>
          </div>
          <p className="text-sm text-fg-muted">
            <span className="font-medium text-fg">{t('advertising.providers.hierarchy')}: </span>
            {p.hierarchy}
          </p>
          {p.limitations && p.limitations.length > 0 && (
            <ul className="list-disc space-y-1 pl-5 text-xs text-fg-muted">
              {p.limitations.map((item) => (
                <li key={item}>{item}</li>
              ))}
            </ul>
          )}
          {!p.configured && p.required_env && p.required_env.length > 0 && (
            <p className="text-xs text-fg-muted">
              <span className="font-medium text-fg">
                {t('advertising.providers.requiredEnv')}:{' '}
              </span>
              <span className="font-mono">{p.required_env.join(', ')}</span>
            </p>
          )}
          <Link
            to={`/advertising/${p.key}`}
            className="text-xs font-medium text-accent hover:underline"
          >
            {t('advertising.providers.openWorkspace')}
          </Link>
          {p.docs_url && (
            <a
              href={p.docs_url}
              target="_blank"
              rel="noopener noreferrer"
              className="mt-auto inline-flex items-center gap-1 text-xs font-medium text-accent hover:underline"
            >
              {t('advertising.providers.docs')}
              <ExternalLink aria-hidden className="size-3.5" />
            </a>
          )}
        </Card>
      ))}
    </div>
  )
}

function AccountsTab() {
  const { t } = useTranslation()
  const { active } = useWorkspace()
  const [connectError, setConnectError] = useState<unknown>(null)
  const [connecting, setConnecting] = useState<string | null>(null)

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

  return (
    <div className="space-y-4">
      <Card className="p-5">
        <h2 className="mb-3 text-base font-semibold">{t('advertising.accounts.connectTitle')}</h2>
        <div className="flex flex-wrap gap-2">
          {(['meta', 'google', 'tiktok', 'linkedin'] as const).map((provider) => (
            <Button
              key={provider}
              variant="secondary"
              disabled={connecting !== null}
              onClick={() => void handleConnect(provider)}
            >
              {t(`advertising.accounts.connect.${provider}`)}
            </Button>
          ))}
        </div>
        {connectError ? (
          <div className="mt-3">
            <FormAlert error={connectError} />
          </div>
        ) : null}
      </Card>

      {query.isPending ? (
        <LoadingState />
      ) : query.isError ? (
        <FormAlert error={query.error} />
      ) : query.data.length === 0 ? (
        <EmptyState
          icon={Megaphone}
          title={t('advertising.accounts.emptyTitle')}
          body={t('advertising.accounts.emptyBody')}
        />
      ) : (
        <div className="grid gap-3 md:grid-cols-2">
          {query.data.map((a) => (
            <Card key={a.id} className="p-4">
              <div className="flex items-start justify-between gap-2">
                <div>
                  <h3 className="text-sm font-semibold">{a.name}</h3>
                  <p className="text-xs text-fg-muted">
                    {a.provider.toUpperCase()} · {a.external_account_id}
                  </p>
                </div>
                <StatusBadge tone={a.status === 'active' ? 'success' : 'warning'}>
                  {a.status}
                </StatusBadge>
              </div>
              <p className="mt-2 text-xs text-fg-muted">
                {a.currency} · {a.timezone}
              </p>
            </Card>
          ))}
        </div>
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
          <NativeSelect
            label={t('advertising.guardrails.autonomyLevel')}
            value={autonomyLevel}
            onChange={(e) => setAutonomyLevel(e.target.value)}
            options={[
              { value: '1', label: t('advertising.guardrails.levels.1') },
              { value: '2', label: t('advertising.guardrails.levels.2') },
              { value: '3', label: t('advertising.guardrails.levels.3') },
              { value: '4', label: t('advertising.guardrails.levels.4') },
            ]}
          />
          <label className="flex items-center gap-2 text-sm md:col-span-2">
            <input
              type="checkbox"
              checked={autoPause}
              onChange={(e) => setAutoPause(e.target.checked)}
            />
            {t('advertising.guardrails.autoPause')}
          </label>
          <div className="md:col-span-2">
            <Button type="submit">{t('advertising.guardrails.save')}</Button>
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

  return (
    <Card className="overflow-x-auto p-5">
      <table className="w-full text-left text-sm">
        <thead className="border-b border-border text-xs text-fg-muted">
          <tr>
            <th className="py-2 pr-4">{t('advertising.fx.pair')}</th>
            <th className="py-2 pr-4">{t('advertising.fx.rate')}</th>
            <th className="py-2 pr-4">{t('advertising.fx.source')}</th>
            <th className="py-2">{t('advertising.fx.asOf')}</th>
          </tr>
        </thead>
        <tbody>
          {query.data.map((r) => (
            <tr
              key={`${r.base_currency}:${r.quote_currency}:${r.as_of_at}`}
              className="border-b border-border/50"
            >
              <td className="py-2 pr-4 font-mono">
                {r.base_currency}/{r.quote_currency}
              </td>
              <td className="py-2 pr-4 font-mono">{r.rate_decimal}</td>
              <td className="py-2 pr-4">{r.source}</td>
              <td className="py-2 text-xs text-fg-muted">
                {new Date(r.as_of_at).toLocaleString()}
              </td>
            </tr>
          ))}
        </tbody>
      </table>
    </Card>
  )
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
