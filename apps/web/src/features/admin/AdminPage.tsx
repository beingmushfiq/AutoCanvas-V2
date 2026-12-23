import { useQuery, useQueryClient } from '@tanstack/react-query'
import { ArrowLeft, CircleCheck, Minus, ShieldAlert, ShieldCheck } from 'lucide-react'
import { useState, type FormEvent } from 'react'
import { useTranslation } from 'react-i18next'
import { Link } from 'react-router'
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
import { NotFoundPage } from '../../app/pages/NotFoundPage.tsx'
import { useCurrentUser } from '../auth/session.ts'

const TABS = ['health', 'controls', 'tenants', 'providers', 'audit'] as const

/**
 * Isolated Platform Operator Master Control Panel (/admin).
 * Visually distinct from tenant workspaces; hidden (404) from non-operators and requires TOTP 2FA.
 */
export function AdminPage() {
  const { t } = useTranslation()
  useDocumentTitle(t('admin.title'))
  const session = useCurrentUser()
  const [tab, setTab] = useState<(typeof TABS)[number]>('health')

  if (session.isPending) return <LoadingState />
  const user = session.data
  if (!user?.is_platform_operator) {
    return <NotFoundPage />
  }

  return (
    <div className="min-h-screen bg-canvas text-fg">
      <header className="border-b border-[#f59e0b]/40 bg-[#0b0f17] px-4 py-3.5 text-[#f8fafc] md:px-8">
        <div className="mx-auto flex max-w-7xl flex-wrap items-center justify-between gap-3">
          <div className="flex items-center gap-3">
            <img
              src="/brand/symbol-dark.svg"
              alt=""
              className="size-6 shrink-0 select-none"
              width={24}
              height={24}
            />
            <span className="inline-flex items-center gap-1.5 rounded-full border border-[#f59e0b]/35 bg-[#f59e0b]/15 px-2.5 py-0.5 text-[11px] font-medium text-[#f59e0b]">
              <ShieldAlert aria-hidden className="size-3" />
              {t('admin.badge')}
            </span>
            <h1 className="text-base font-semibold tracking-tight text-[#f8fafc]">
              {t('admin.title')}
            </h1>
          </div>
          <Link
            to="/home"
            className="inline-flex items-center gap-1.5 rounded-control border border-white/15 bg-white/5 px-3 py-1.5 text-xs font-medium text-[#e2e8f0] transition-colors hover:bg-white/10"
          >
            <ArrowLeft aria-hidden className="size-3.5" />
            {t('admin.backToApp')}
          </Link>
        </div>
      </header>

      <main className="page-frame">
        {!user.two_factor_enabled ? (
          <Card title={t('admin.mfaTitle')}>
            <Notice tone="warning">{t('admin.mfaBody')}</Notice>
            <div className="mt-4">
              <Link
                to="/settings?tab=security"
                className="inline-flex items-center gap-2 rounded-control bg-accent px-4 py-2 text-sm font-medium text-accent-contrast"
              >
                <ShieldCheck aria-hidden className="size-4" />
                {t('admin.mfaAction')}
              </Link>
            </div>
          </Card>
        ) : (
          <Tabs
            label={t('admin.title')}
            value={tab}
            onValueChange={(v) => setTab(v as (typeof TABS)[number])}
            tabs={TABS.map((k) => ({
              value: k,
              label: t(`admin.tabs.${k}`),
              content:
                k !== tab ? null : k === 'health' ? (
                  <HealthTab />
                ) : k === 'controls' ? (
                  <ControlsTab />
                ) : k === 'tenants' ? (
                  <TenantsTab />
                ) : k === 'providers' ? (
                  <ProvidersTab />
                ) : (
                  <AuditTab />
                ),
            }))}
          />
        )}
      </main>
    </div>
  )
}

function HealthTab() {
  const { t } = useTranslation()
  const health = useQuery({
    queryKey: ['admin', 'health'],
    queryFn: async () => unwrap(await api.GET('/admin/health')).data,
  })
  if (health.isPending) return <LoadingState />
  if (!health.data) return <FormAlert error={health.error} />
  const h = health.data

  return (
    <div className="grid gap-4 md:grid-cols-2">
      <Card title={t('admin.health.status')}>
        <div className="mb-3 flex items-center gap-3 text-sm">
          <StatusBadge tone={h.status === 'ok' ? 'success' : 'warning'}>{h.status}</StatusBadge>
          <span className="text-fg-muted">{h.env}</span>
        </div>
        <ul className="flex flex-col gap-1.5 text-sm">
          {Object.entries(h.checks).map(([k, v]) => (
            <li key={k} className="flex justify-between">
              <span className="capitalize">{k}</span>
              <span className={v === 'ok' ? 'text-success' : 'text-danger'}>{v}</span>
            </li>
          ))}
        </ul>
      </Card>
      <Card title={t('admin.health.operations')}>
        <ul className="flex flex-col gap-1.5 text-sm tabular-nums">
          <li className="flex justify-between">
            <span>{t('admin.health.queue')}</span>
            <span>
              {h.queue.connection} ({h.queue.pending ?? '—'})
            </span>
          </li>
          <li className="flex justify-between">
            <span>{t('admin.health.failedJobs')}</span>
            <span>{h.failed_jobs}</span>
          </li>
          <li className="flex justify-between">
            <span>{t('admin.health.scheduler')}</span>
            <span>{h.scheduler.stale ? t('admin.health.stale') : t('admin.health.healthy')}</span>
          </li>
          <li className="flex justify-between">
            <span>{t('admin.health.workspaces')}</span>
            <span>{h.counts.workspaces ?? 0}</span>
          </li>
          <li className="flex justify-between">
            <span>{t('admin.health.activeSubscriptions')}</span>
            <span>{h.counts.active_subscriptions ?? 0}</span>
          </li>
        </ul>
      </Card>
    </div>
  )
}

function ControlsTab() {
  const { t } = useTranslation()
  const qc = useQueryClient()
  const [reason, setReason] = useState('')
  const [error, setError] = useState<unknown>(null)
  const [busyKey, setBusyKey] = useState<string | null>(null)

  const controls = useQuery({
    queryKey: ['admin', 'controls'],
    queryFn: async () => unwrap(await api.GET('/admin/controls')).data,
  })

  async function toggle(key: string, nextValue: boolean) {
    setBusyKey(key)
    setError(null)
    try {
      unwrap(
        await api.PUT('/admin/controls/{controlKey}', {
          params: { path: { controlKey: key } },
          body: { value: nextValue, reason: reason.trim() },
        }),
      )
      setReason('')
      await qc.invalidateQueries({ queryKey: ['admin'] })
    } catch (e) {
      setError(e)
    } finally {
      setBusyKey(null)
    }
  }

  if (controls.isPending) return <LoadingState />
  if (!controls.data) return <FormAlert error={controls.error} />

  return (
    <div className="flex flex-col gap-4">
      <Notice>{t('admin.controls.note')}</Notice>
      <FormAlert error={error} />
      <div className="max-w-xl">
        <TextField
          label={t('admin.controls.reason')}
          value={reason}
          onChange={(e) => setReason(e.target.value)}
          placeholder={t('admin.controls.reasonPlaceholder')}
        />
      </div>
      <div className="grid gap-3 md:grid-cols-2">
        {controls.data.map((c) => (
          <Card key={c.key} title={c.key}>
            <p className="mb-2 text-xs text-fg-muted">{c.description}</p>
            <div className="flex items-center justify-between gap-3">
              <StatusBadge tone={c.value ? 'warning' : 'info'}>
                {c.value ? t('admin.controls.on') : t('admin.controls.off')}
              </StatusBadge>
              <Button
                size="sm"
                variant={c.value ? 'secondary' : 'danger'}
                disabled={reason.trim().length < 5 || busyKey !== null}
                loading={busyKey === c.key}
                onClick={() => toggle(c.key, !c.value)}
              >
                {c.value ? t('admin.controls.turnOff') : t('admin.controls.turnOn')}
              </Button>
            </div>
            {c.reason && (
              <p className="mt-2 text-xs text-fg-muted">
                {t('admin.controls.lastReason', { reason: c.reason })}
              </p>
            )}
          </Card>
        ))}
      </div>
    </div>
  )
}

function TenantsTab() {
  const { t } = useTranslation()
  const qc = useQueryClient()
  const [q, setQ] = useState('')
  const [grantReason, setGrantReason] = useState('')
  const [scope, setScope] = useState<'diagnostics' | 'billing_status'>('diagnostics')
  const [error, setError] = useState<unknown>(null)

  const tenants = useQuery({
    queryKey: ['admin', 'tenants', q],
    queryFn: async () =>
      unwrap(await api.GET('/admin/tenants', { params: { query: { q: q || undefined } } })).data,
  })

  async function grant(workspaceId: string, e: FormEvent) {
    e.preventDefault()
    setError(null)
    try {
      unwrap(
        await api.POST('/admin/tenants/{workspaceId}/support-access', {
          params: { path: { workspaceId } },
          body: { reason: grantReason, scope, duration_minutes: 60 },
        }),
      )
      setGrantReason('')
      await qc.invalidateQueries({ queryKey: ['admin', 'tenants'] })
    } catch (err) {
      setError(err)
    }
  }

  return (
    <div className="flex flex-col gap-4">
      <Notice>{t('admin.tenants.note')}</Notice>
      <FormAlert error={error} />
      <div className="grid gap-3 md:grid-cols-3">
        <TextField
          label={t('admin.tenants.search')}
          value={q}
          onChange={(e) => setQ(e.target.value)}
        />
        <TextField
          label={t('admin.tenants.grantReason')}
          value={grantReason}
          onChange={(e) => setGrantReason(e.target.value)}
        />
        <NativeSelect
          label={t('admin.tenants.scope')}
          value={scope}
          onChange={(e) => setScope(e.target.value as 'diagnostics' | 'billing_status')}
          options={[
            { value: 'diagnostics', label: 'Diagnostics' },
            { value: 'billing_status', label: 'Billing status' },
          ]}
        />
      </div>
      {tenants.isPending ? (
        <LoadingState />
      ) : (
        <div className="overflow-x-auto rounded-card border border-border bg-surface">
          <table className="w-full text-sm">
            <thead className="border-b border-border text-start text-xs text-fg-muted">
              <tr>
                <th className="px-3 py-2 text-start">{t('admin.tenants.workspace')}</th>
                <th className="px-3 py-2 text-start">{t('admin.tenants.plan')}</th>
                <th className="px-3 py-2 text-start">{t('admin.tenants.counts')}</th>
                <th className="px-3 py-2 text-start">{t('admin.tenants.support')}</th>
              </tr>
            </thead>
            <tbody className="divide-y divide-border">
              {(tenants.data ?? []).map((ws) => (
                <tr key={ws.id}>
                  <td className="px-3 py-2">
                    <p className="font-medium">{ws.name}</p>
                    <p className="text-xs text-fg-muted">{ws.type}</p>
                  </td>
                  <td className="px-3 py-2">
                    <span className="capitalize">{ws.plan_key}</span>
                    {ws.subscription_status && (
                      <span className="ms-1 text-xs text-fg-muted">
                        ({ws.subscription_status}
                        {ws.subscription_currency ? ` · ${ws.subscription_currency}` : ''})
                      </span>
                    )}
                  </td>
                  <td className="px-3 py-2 text-xs text-fg-muted tabular-nums">
                    {ws.member_count}m · {ws.brand_count}b · {ws.social_account_count}a
                  </td>
                  <td className="px-3 py-2">
                    {ws.active_support_grant ? (
                      <Button
                        size="sm"
                        variant="ghost"
                        onClick={async () => {
                          await api.DELETE('/admin/support-access/{grantId}', {
                            params: {
                              path: { grantId: String(ws.active_support_grant?.id ?? '') },
                            },
                          })
                          await qc.invalidateQueries({ queryKey: ['admin', 'tenants'] })
                        }}
                      >
                        {t('admin.tenants.revoke')}
                      </Button>
                    ) : (
                      <form onSubmit={(e) => grant(ws.id, e)}>
                        <Button
                          size="sm"
                          variant="secondary"
                          type="submit"
                          disabled={grantReason.trim().length < 5}
                        >
                          {t('admin.tenants.grant')}
                        </Button>
                      </form>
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

const READINESS_CHECKS = [
  'code_implemented',
  'unit_tested',
  'contract_tested',
  'test_account_verified',
  'credentials_configured',
  'provider_approved',
  'live_account_verified',
  'production_verified',
] as const

function ProvidersTab() {
  const { t } = useTranslation()
  const providers = useQuery({
    queryKey: ['admin', 'providers'],
    queryFn: async () => unwrap(await api.GET('/admin/providers')).data,
  })
  // The technical detail customers no longer see (API versions, credentials, approvals) lives here.
  const readiness = useQuery({
    queryKey: ['admin', 'advertising', 'readiness'],
    queryFn: async () => unwrap(await api.GET('/admin/advertising/readiness')).data,
  })
  if (providers.isPending) return <LoadingState />
  if (!providers.data) return <FormAlert error={providers.error} />

  return (
    <div className="flex flex-col gap-8">
      <ul className="divide-y divide-border overflow-hidden rounded-card border border-border bg-surface">
        {providers.data.map((p) => (
          <li
            key={`${p.group}-${p.key}`}
            className="flex flex-wrap items-center gap-x-4 gap-y-1 px-4 py-3 text-[13px]"
          >
            <span className="min-w-0 flex-1">
              <span className="block font-medium text-fg">{p.label}</span>
              <span className="block text-xs text-fg-subtle">
                {t(`admin.providers.groups.${p.group}`, { defaultValue: p.group })}
                {p.detail ? ` · ${p.detail}` : ''}
              </span>
            </span>
            <StatusBadge
              tone={
                p.status === 'configured'
                  ? 'success'
                  : p.status === 'simulated'
                    ? 'info'
                    : 'warning'
              }
            >
              {t(`admin.providers.status.${p.status}`)}
            </StatusBadge>
          </li>
        ))}
      </ul>

      <section aria-labelledby="ad-readiness">
        <h2 id="ad-readiness" className="text-[15px] font-semibold text-fg">
          {t('admin.readiness.title')}
        </h2>
        <p className="mt-1 mb-3 text-xs text-fg-subtle">{t('admin.readiness.note')}</p>
        {readiness.isPending ? (
          <LoadingState rows={4} />
        ) : !readiness.data ? (
          <FormAlert error={readiness.error} />
        ) : (
          <div className="overflow-x-auto rounded-card border border-border bg-surface">
            <table className="w-full text-[13px]">
              <caption className="sr-only">{t('admin.readiness.title')}</caption>
              <thead className="border-b border-border bg-canvas text-xs text-fg-subtle">
                <tr>
                  <th scope="col" className="px-4 py-2 text-start font-medium">
                    {t('admin.readiness.network')}
                  </th>
                  <th scope="col" className="px-4 py-2 text-start font-medium">
                    {t('admin.readiness.apiVersion')}
                  </th>
                  {READINESS_CHECKS.map((check) => (
                    <th key={check} scope="col" className="px-3 py-2 text-center font-medium">
                      {t(`admin.readiness.checks.${check}`)}
                    </th>
                  ))}
                </tr>
              </thead>
              <tbody className="divide-y divide-border">
                {readiness.data.map((row) => (
                  <tr key={row.provider}>
                    <th scope="row" className="px-4 py-2.5 text-start font-medium text-fg">
                      {t(`advertising.networks.${row.provider}`, { defaultValue: row.provider })}
                    </th>
                    <td className="px-4 py-2.5 font-mono text-xs text-fg-muted">
                      {row.api_version}
                    </td>
                    {READINESS_CHECKS.map((check) => (
                      <td key={check} className="px-3 py-2.5 text-center">
                        {row[check] ? (
                          <CircleCheck aria-hidden className="mx-auto size-4 text-success" />
                        ) : (
                          <Minus aria-hidden className="mx-auto size-4 text-fg-subtle" />
                        )}
                        <span className="sr-only">
                          {row[check] ? t('admin.readiness.yes') : t('admin.readiness.no')}
                        </span>
                      </td>
                    ))}
                  </tr>
                ))}
              </tbody>
            </table>
          </div>
        )}
      </section>
    </div>
  )
}

function AuditTab() {
  const { t, i18n } = useTranslation()
  const logs = useQuery({
    queryKey: ['admin', 'audit-logs'],
    queryFn: async () => unwrap(await api.GET('/admin/audit-logs')).data,
  })
  if (logs.isPending) return <LoadingState />
  if (!logs.data) return <FormAlert error={logs.error} />

  return (
    <Card title={t('admin.tabs.audit')}>
      {logs.data.length === 0 ? (
        <p className="text-sm text-fg-muted">{t('admin.audit.empty')}</p>
      ) : (
        <ol className="flex flex-col divide-y divide-border text-sm">
          {logs.data.map((entry) => (
            <li key={entry.id} className="flex flex-wrap justify-between gap-2 py-2">
              <div>
                <p className="font-medium">{entry.action}</p>
                <p className="text-xs text-fg-muted">
                  {entry.operator_name ?? 'CLI'} · {entry.target_type ?? ''} {entry.target_id ?? ''}
                  {entry.reason ? ` — ${entry.reason}` : ''}
                </p>
              </div>
              <span className="text-xs text-fg-muted tabular-nums">
                {new Date(entry.occurred_at).toLocaleString(i18n.language)}
              </span>
            </li>
          ))}
        </ol>
      )}
    </Card>
  )
}
