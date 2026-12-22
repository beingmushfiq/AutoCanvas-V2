import { useQuery } from '@tanstack/react-query'
import { Download } from 'lucide-react'
import { useState } from 'react'
import { useTranslation } from 'react-i18next'
import { LoadingState } from '../../components/states/LoadingState.tsx'
import { Card } from '../../components/ui/Card.tsx'
import { FormAlert } from '../../components/ui/FormAlert.tsx'
import { NativeSelect } from '../../components/ui/NativeSelect.tsx'
import { Notice } from '../../components/ui/Notice.tsx'
import { api, unwrap } from '../../lib/api.ts'
import { useWorkspace } from '../workspaces/workspaceStore.ts'
import { siteKeys, type SiteDetail } from './webApi.ts'

/** Privacy-aware first-party site analytics & client handover ZIP export (Stage 16). */
export function SiteAnalytics({ site }: { site: SiteDetail }) {
  const { t, i18n } = useTranslation()
  const { active } = useWorkspace()
  const [days, setDays] = useState<7 | 30 | 90>(30)

  const analytics = useQuery({
    queryKey: [...siteKeys.site(active.id, site.id), 'analytics', days],
    queryFn: async () =>
      unwrap(
        await api.GET('/workspaces/{workspaceId}/websites/{projectId}/analytics', {
          params: { path: { workspaceId: active.id, projectId: site.id }, query: { days } },
        }),
      ).data,
  })

  const exportUrl = `/api/v1/workspaces/${active.id}/websites/${site.id}/export`

  return (
    <div className="grid gap-5 lg:grid-cols-2">
      <Card title={t('site.analytics.title')}>
        <div className="mb-3 w-48">
          <NativeSelect
            label={t('site.analytics.period')}
            value={String(days)}
            onChange={(e) => setDays(Number(e.target.value) as 7 | 30 | 90)}
            options={[7, 30, 90].map((d) => ({
              value: String(d),
              label: t('site.analytics.days', { days: d }),
            }))}
          />
        </div>
        {analytics.isPending ? (
          <LoadingState />
        ) : !analytics.data ? (
          <FormAlert error={analytics.error} />
        ) : (
          <div className="flex flex-col gap-4 text-sm">
            <Notice>{analytics.data.privacy_note}</Notice>
            <p className="text-lg font-semibold tabular-nums">
              {t('site.analytics.totalViews')}:{' '}
              {analytics.data.total_views.toLocaleString(i18n.language)}
            </p>
            {analytics.data.total_views === 0 ? (
              <p className="text-fg-muted">{t('site.analytics.none')}</p>
            ) : (
              <div className="grid gap-4 sm:grid-cols-2">
                <div>
                  <h3 className="mb-1 text-xs font-medium text-fg-muted uppercase">
                    {t('site.analytics.topPaths')}
                  </h3>
                  <ul className="flex flex-col gap-1">
                    {analytics.data.top_paths.map((row) => (
                      <li key={row.path} className="flex justify-between gap-2">
                        <span className="truncate">{row.path}</span>
                        <span className="tabular-nums">{row.views}</span>
                      </li>
                    ))}
                  </ul>
                </div>
                <div>
                  <h3 className="mb-1 text-xs font-medium text-fg-muted uppercase">
                    {t('site.analytics.topReferrers')}
                  </h3>
                  <ul className="flex flex-col gap-1">
                    {analytics.data.top_referrers.map((row) => (
                      <li key={row.host} className="flex justify-between gap-2">
                        <span className="truncate">{row.host}</span>
                        <span className="tabular-nums">{row.views}</span>
                      </li>
                    ))}
                  </ul>
                </div>
              </div>
            )}
          </div>
        )}
      </Card>

      <Card title={t('site.analytics.exportTitle')}>
        <p className="mb-4 text-sm text-fg-muted">{t('site.analytics.exportBody')}</p>
        <a
          href={exportUrl}
          className="inline-flex items-center gap-2 rounded-control border border-border bg-surface px-3.5 py-2 text-sm font-medium shadow-card transition-colors hover:bg-surface-muted"
        >
          <Download aria-hidden className="size-4" />
          {t('site.analytics.exportButton')}
        </a>
      </Card>
    </div>
  )
}
