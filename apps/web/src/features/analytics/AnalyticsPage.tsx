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
import { FilterMenu } from '../../components/ui/FilterMenu.tsx'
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
    <div className="page-frame">
      <PageHeader
        title={t('nav.modules.analytics.label')}
        description={
          brand
            ? t('analytics.descriptionBrand', { brand: brand.name })
            : t('analytics.description')
        }
        actions={
          <>
            <FilterMenu
              label={t('analytics.period')}
              value={String(days)}
              onChange={(value) => setDays(Number(value))}
              options={[30, 7, 90].map((d) => ({
                value: String(d),
                label: t('analytics.lastDays', { count: d }),
              }))}
            />
            {can('content.create') && (
              <Button
                size="sm"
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
              <Button asChild size="sm">
                <a href={exportUrl} download>
                  <Download aria-hidden className="size-4" />
                  {t('analytics.export')}
                </a>
              </Button>
            ) : (
              <Button
                size="sm"
                icon={<Download aria-hidden className="size-4" />}
                unavailableReason={t('analytics.exportNoPermission')}
                hintAlign="end"
              >
                {t('analytics.export')}
              </Button>
            )}
          </>
        }
      />
      <p className="-mt-3 mb-6 max-w-3xl text-xs text-fg-subtle">
        {t('analytics.basis', { from, to })}
      </p>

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

      <div className="flex flex-col gap-8">
        {overview.data?.accounts.map((row) => (
          <section key={row.account.id} aria-labelledby={`account-${row.account.id}`}>
            <div className="mb-3 flex flex-wrap items-baseline gap-x-3 gap-y-1">
              <h2 id={`account-${row.account.id}`} className="text-[15px] font-semibold text-fg">
                {row.account.name}
              </h2>
              {row.is_simulated && (
                <span className="rounded-full bg-warning/15 px-2 py-0.5 text-xs font-medium text-warning">
                  {t('feed.simulated')}
                </span>
              )}
              <span className="text-xs text-fg-subtle">
                {row.last_synced_at
                  ? t('analytics.synced', {
                      time: new Date(row.last_synced_at).toLocaleString(i18n.language, {
                        dateStyle: 'medium',
                        timeStyle: 'short',
                      }),
                    })
                  : t('analytics.notSyncedYet')}
              </span>
              {row.sync_error && <span className="text-xs text-danger">{row.sync_error}</span>}
            </div>
            <div className="grid items-start gap-3 sm:grid-cols-2 xl:grid-cols-4">
              {ACCOUNT_METRICS.map((key) => {
                const m = row.metrics[key] as AccountMetric | undefined
                const def = defs.get(key)
                return m && def ? (
                  <MetricTile key={key} metric={m} def={def} format={(n) => nf.format(n)} />
                ) : null
              })}
            </div>
          </section>
        ))}

        {content.data && content.data.length > 0 && (
          <section aria-labelledby="analytics-posts">
            <h2 id="analytics-posts" className="text-[15px] font-semibold text-fg">
              {t('analytics.posts')}
            </h2>
            <p className="mt-1 mb-3 text-xs text-fg-subtle">{t('analytics.postsNote')}</p>
            <div className="overflow-x-auto rounded-card border border-border bg-surface">
              <table className="w-full text-[13px]">
                <caption className="sr-only">{t('analytics.posts')}</caption>
                <thead className="border-b border-border bg-canvas text-xs text-fg-subtle">
                  <tr>
                    <th scope="col" className="px-4 py-2 text-start font-medium">
                      {t('analytics.post')}
                    </th>
                    <th scope="col" className="px-4 py-2 text-start font-medium">
                      {t('analytics.account')}
                    </th>
                    {(['post_impressions', 'post_likes', 'post_comments'] as const).map((k) => (
                      <th key={k} scope="col" className="px-4 py-2 text-end font-medium">
                        {defs.get(k)?.label ?? k}
                      </th>
                    ))}
                  </tr>
                </thead>
                <tbody className="divide-y divide-border">
                  {content.data.map((p) => (
                    <tr key={p.destination_id}>
                      <td className="px-4 py-2.5">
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
                      <td className="px-4 py-2.5 text-fg-muted">
                        {p.account.name}
                        {p.is_simulated && (
                          <span className="ms-1 text-xs text-warning">({t('feed.simulated')})</span>
                        )}
                      </td>
                      {(['post_impressions', 'post_likes', 'post_comments'] as const).map((k) => {
                        const v = p.metrics[k]
                        return (
                          <td key={k} className="px-4 py-2.5 text-end tabular">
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
          </section>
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
      className="flex flex-col gap-2 rounded-card border border-border bg-surface p-4"
      aria-label={def.label}
    >
      <div className="flex items-baseline justify-between gap-2">
        <h3 className="text-[13px] font-medium text-fg-muted">{def.label}</h3>
        <span className="text-[11px] text-fg-subtle">
          {def.source === 'autocanvas'
            ? t('analytics.sourceAutoCanvas')
            : t('analytics.sourceNetwork')}
        </span>
      </div>
      {metric.status === 'available' && metric.summary !== null ? (
        <p className="text-[28px] leading-8 font-semibold tracking-[-0.02em] text-fg tabular">
          {format(metric.summary)}
          <span className="ms-1.5 text-xs font-normal tracking-normal text-fg-subtle">
            {def.kind === 'stock' ? t('analytics.latest') : t('analytics.total')}
          </span>
        </p>
      ) : (
        <p className="text-[13px] text-fg-subtle">
          {metric.status === 'unavailable'
            ? (metric.reason ?? t('analytics.status.unavailable'))
            : t('analytics.notCollectedYet')}
        </p>
      )}
      {metric.status === 'available' && (
        <LineChart points={metric.series} label={def.label} format={format} />
      )}
      <p className="text-xs leading-5 text-fg-subtle">{def.description}</p>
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
