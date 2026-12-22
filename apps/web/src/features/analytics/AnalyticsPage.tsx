import { useMutation, useQuery } from '@tanstack/react-query'
import { ChartColumn, Download, Sparkles } from 'lucide-react'
import { useState } from 'react'
import { useTranslation } from 'react-i18next'
import { Link } from 'react-router'
import type { components } from '@autocanvas/api-client'
import { PageHeader } from '../../app/pages/PageHeader.tsx'
import { LineChart } from '../../components/charts/LineChart.tsx'
import { EmptyState } from '../../components/states/EmptyState.tsx'
import { ErrorState } from '../../components/states/ErrorState.tsx'
import { LoadingState } from '../../components/states/LoadingState.tsx'
import { Button } from '../../components/ui/Button.tsx'
import { Card } from '../../components/ui/Card.tsx'
import { NativeSelect } from '../../components/ui/NativeSelect.tsx'
import { Notice } from '../../components/ui/Notice.tsx'
import { api, ApiError, unwrap } from '../../lib/api.ts'
import { useDocumentTitle } from '../../lib/hooks/useDocumentTitle.ts'
import { useAiProviders } from '../ai/aiApi.ts'
import { useActiveBrand } from '../brands/activeBrand.ts'
import { useWorkspace } from '../workspaces/workspaceStore.ts'

type AccountMetric = components['schemas']['AccountMetric']
type Definition = components['schemas']['MetricDefinition']

const ACCOUNT_METRICS = ['followers', 'impressions', 'engagements', 'posts_published'] as const

function range(days: number): { from: string; to: string } {
  const to = new Date()
  const from = new Date(
    Date.UTC(to.getUTCFullYear(), to.getUTCMonth(), to.getUTCDate() - (days - 1)),
  )
  return { from: from.toISOString().slice(0, 10), to: to.toISOString().slice(0, 10) }
}

/** Analytics (Design.md §4.9): period, source and freshness on every number. */
export function AnalyticsPage() {
  const { t, i18n } = useTranslation()
  useDocumentTitle(t('nav.modules.analytics.label'))
  const { active, can } = useWorkspace()
  const { active: brand } = useActiveBrand()
  const [days, setDays] = useState(30)
  const [period] = useState(() => ({ 7: range(7), 30: range(30), 90: range(90) }))
  const [insightJobId, setInsightJobId] = useState<string | null>(null)
  const { from, to } = period[days as 7 | 30 | 90]
  const query = { from, to, brand_id: brand?.id }
  const nf = new Intl.NumberFormat(i18n.language)
  const providers = useAiProviders(active.id, can('content.create'))

  const requestInsights = useMutation({
    mutationFn: async () => {
      const provider = providers.data?.find(
        (p) => p.managed.available || (p.byok.key && p.byok.key.status !== 'invalid'),
      )
      return unwrap(
        await api.POST('/workspaces/{workspaceId}/analytics/insights', {
          params: { path: { workspaceId: active.id } },
          body: {
            brand_id: brand?.id ?? '',
            from,
            to,
            provider: provider?.key ?? 'simulated',
            billing_mode: 'auto',
          },
        }),
      ).data
    },
    onSuccess: (d) => setInsightJobId(d.generation_id),
  })
  const insightJob = useQuery({
    queryKey: ['workspaces', active.id, 'ai', 'generation', insightJobId],
    enabled: insightJobId !== null,
    queryFn: async () =>
      unwrap(
        await api.GET('/workspaces/{workspaceId}/ai/generations/{aiGenerationId}', {
          params: { path: { workspaceId: active.id, aiGenerationId: insightJobId ?? '' } },
        }),
      ).data,
    refetchInterval: (q) =>
      q.state.data?.status === 'completed' || q.state.data?.status === 'failed' ? false : 1500,
  })

  const overview = useQuery({
    queryKey: ['workspaces', active.id, 'analytics', 'overview', query],
    queryFn: async () =>
      unwrap(
        await api.GET('/workspaces/{workspaceId}/analytics/overview', {
          params: { path: { workspaceId: active.id }, query },
        }),
      ).data,
  })
  const content = useQuery({
    queryKey: ['workspaces', active.id, 'analytics', 'content', query],
    queryFn: async () =>
      unwrap(
        await api.GET('/workspaces/{workspaceId}/analytics/content', {
          params: { path: { workspaceId: active.id }, query },
        }),
      ).data,
  })
  const defs = new Map<string, Definition>(
    (overview.data?.definitions ?? []).map((d) => [d.key, d]),
  )
  const exportUrl = `/api/v1/workspaces/${active.id}/analytics/export?${new URLSearchParams({ from, to, ...(brand ? { brand_id: brand.id } : {}) }).toString()}`

  return (
    <div className="mx-auto w-full max-w-7xl px-4 py-7 md:px-8 md:py-9">
      <PageHeader
        eyebrow={t('nav.groups.growth')}
        title={t('nav.modules.analytics.label')}
        description={
          brand
            ? t('analytics.descriptionBrand', { brand: brand.name })
            : t('analytics.description')
        }
        actions={
          <div className="flex items-end gap-2">
            <div className="w-40">
              <NativeSelect
                label={t('analytics.period')}
                value={String(days)}
                onChange={(e) => setDays(Number(e.target.value))}
                options={[7, 30, 90].map((d) => ({
                  value: String(d),
                  label: t('analytics.lastDays', { count: d }),
                }))}
              />
            </div>
            {can('content.create') && (
              <Button
                icon={<Sparkles aria-hidden className="size-4" />}
                loading={
                  requestInsights.isPending ||
                  (insightJobId !== null &&
                    insightJob.data?.status !== 'completed' &&
                    insightJob.data?.status !== 'failed')
                }
                unavailableReason={!brand ? t('analytics.insights.needBrand') : undefined}
                onClick={() => requestInsights.mutate()}
              >
                {t('analytics.insights.button')}
              </Button>
            )}
            {can('analytics.export') ? (
              <Button asChild>
                <a href={exportUrl} download>
                  <Download aria-hidden className="size-4" />
                  {t('analytics.export')}
                </a>
              </Button>
            ) : (
              <Button
                icon={<Download aria-hidden className="size-4" />}
                unavailableReason={t('analytics.exportNoPermission')}
                hintAlign="end"
              >
                {t('analytics.export')}
              </Button>
            )}
          </div>
        }
      />
      <div className="mb-5">
        <Notice>{t('analytics.basis', { from, to })}</Notice>
      </div>

      {insightJobId && (
        <div className="mb-5">
          <Card title={t('analytics.insights.title')}>
            {insightJob.data?.status === 'completed' ? (
              <div className="flex flex-col gap-2">
                {insightJob.data.outputs.map((o) => (
                  <p key={o.id} className="text-sm whitespace-pre-wrap">
                    {o.text}
                  </p>
                ))}
                <p className="text-xs text-fg-muted">{t('analytics.insights.note')}</p>
              </div>
            ) : insightJob.data?.status === 'failed' ? (
              <p className="text-sm text-danger">{insightJob.data.error?.message}</p>
            ) : (
              <p className="text-sm text-fg-muted">{t('analytics.insights.generating')}</p>
            )}
          </Card>
        </div>
      )}

      {overview.isPending && <LoadingState />}
      {overview.isError && (
        <ErrorState
          requestId={overview.error instanceof ApiError ? overview.error.requestId : undefined}
          onRetry={() => void overview.refetch()}
        />
      )}
      {overview.data && overview.data.accounts.length === 0 && (
        <EmptyState
          icon={ChartColumn}
          title={t('analytics.emptyTitle')}
          body={t('analytics.emptyBody')}
          action={
            can('connection.manage') ? (
              <Button asChild variant="primary">
                <Link to="/settings?tab=connections">{t('feed.empty.connect')}</Link>
              </Button>
            ) : undefined
          }
        />
      )}

      <div className="flex flex-col gap-5">
        {overview.data?.accounts.map((row) => (
          <Card key={row.account.id} title={row.account.name}>
            <div className="mb-3 flex flex-wrap items-center gap-2 text-xs text-fg-muted">
              {row.is_simulated && (
                <span className="rounded-full bg-warning/15 px-2 py-0.5 font-medium text-warning">
                  {t('feed.simulated')}
                </span>
              )}
              <span>
                {row.last_synced_at
                  ? t('analytics.synced', {
                      time: new Date(row.last_synced_at).toLocaleString(i18n.language, {
                        dateStyle: 'medium',
                        timeStyle: 'short',
                      }),
                    })
                  : t('analytics.notSyncedYet')}
              </span>
              {row.sync_error && <span className="text-danger">{row.sync_error}</span>}
            </div>
            <div className="grid gap-4 sm:grid-cols-2">
              {ACCOUNT_METRICS.map((key) => {
                const m = row.metrics[key] as AccountMetric | undefined
                const def = defs.get(key)
                return m && def ? (
                  <MetricTile key={key} metric={m} def={def} format={(n) => nf.format(n)} />
                ) : null
              })}
            </div>
          </Card>
        ))}

        {content.data && content.data.length > 0 && (
          <Card title={t('analytics.posts')}>
            <p className="mb-3 text-xs text-fg-muted">{t('analytics.postsNote')}</p>
            <div className="overflow-x-auto">
              <table className="w-full text-sm">
                <caption className="sr-only">{t('analytics.posts')}</caption>
                <thead className="text-xs text-fg-muted">
                  <tr>
                    <th scope="col" className="py-1 text-start font-medium">
                      {t('analytics.post')}
                    </th>
                    <th scope="col" className="py-1 text-start font-medium">
                      {t('analytics.account')}
                    </th>
                    {(['post_impressions', 'post_likes', 'post_comments'] as const).map((k) => (
                      <th key={k} scope="col" className="py-1 text-end font-medium">
                        {defs.get(k)?.label ?? k}
                      </th>
                    ))}
                  </tr>
                </thead>
                <tbody className="divide-y divide-border">
                  {content.data.map((p) => (
                    <tr key={p.destination_id}>
                      <td className="py-2">
                        <Link
                          to={`/content/${p.content_id}`}
                          className="font-medium hover:text-accent"
                        >
                          {p.title}
                        </Link>
                        <span className="block text-xs text-fg-muted">
                          {p.published_at
                            ? new Date(p.published_at).toLocaleDateString(i18n.language, {
                                dateStyle: 'medium',
                              })
                            : ''}
                        </span>
                      </td>
                      <td className="py-2 text-fg-muted">
                        {p.account.name}
                        {p.is_simulated && (
                          <span className="ms-1 text-xs text-warning">({t('feed.simulated')})</span>
                        )}
                      </td>
                      {(['post_impressions', 'post_likes', 'post_comments'] as const).map((k) => {
                        const v = p.metrics[k]
                        return (
                          <td key={k} className="py-2 text-end tabular">
                            {v?.status === 'available' && v.value !== null ? (
                              nf.format(v.value)
                            ) : (
                              <span className="text-xs text-fg-muted">
                                {t(`analytics.status.${v?.status ?? 'not_collected'}`)}
                              </span>
                            )}
                          </td>
                        )
                      })}
                    </tr>
                  ))}
                </tbody>
              </table>
            </div>
          </Card>
        )}
      </div>
    </div>
  )
}

function MetricTile({
  metric,
  def,
  format,
}: {
  metric: AccountMetric
  def: Definition
  format: (n: number) => string
}) {
  const { t, i18n } = useTranslation()
  return (
    <section
      className="flex flex-col gap-2 rounded-control border border-border p-3"
      aria-label={def.label}
    >
      <div className="flex items-baseline justify-between gap-2">
        <h3 className="text-sm font-medium">{def.label}</h3>
        <span className="text-xs text-fg-muted">
          {def.source === 'autocanvas'
            ? t('analytics.sourceAutoCanvas')
            : t('analytics.sourceNetwork')}
        </span>
      </div>
      {metric.status === 'available' && metric.summary !== null ? (
        <p className="font-mono text-2xl font-semibold tracking-tight text-fg tabular">
          {format(metric.summary)}
          <span className="ms-1.5 font-sans text-xs font-normal text-fg-muted">
            {def.kind === 'stock' ? t('analytics.latest') : t('analytics.total')}
          </span>
        </p>
      ) : (
        <p className="text-sm text-fg-muted">
          {metric.status === 'unavailable'
            ? (metric.reason ?? t('analytics.status.unavailable'))
            : t('analytics.notCollectedYet')}
        </p>
      )}
      {metric.status === 'available' && (
        <LineChart points={metric.series} label={def.label} format={format} />
      )}
      <p className="text-xs text-fg-muted">{def.description}</p>
      {metric.status === 'available' && (
        <details className="text-xs">
          <summary className="cursor-pointer text-fg-muted hover:text-fg">
            {t('analytics.showTable')}
          </summary>
          <table className="mt-2 w-full">
            <caption className="sr-only">{def.label}</caption>
            <thead className="text-fg-muted">
              <tr>
                <th scope="col" className="text-start font-medium">
                  {t('analytics.day')}
                </th>
                <th scope="col" className="text-end font-medium">
                  {def.label}
                </th>
              </tr>
            </thead>
            <tbody>
              {metric.series.map((p) => (
                <tr key={p.date}>
                  <td>
                    {new Date(`${p.date}T00:00:00Z`).toLocaleDateString(i18n.language, {
                      dateStyle: 'medium',
                      timeZone: 'UTC',
                    })}
                  </td>
                  <td className="text-end tabular">
                    {p.value === null ? t('analytics.notCollected') : format(p.value)}
                  </td>
                </tr>
              ))}
            </tbody>
          </table>
        </details>
      )}
    </section>
  )
}
