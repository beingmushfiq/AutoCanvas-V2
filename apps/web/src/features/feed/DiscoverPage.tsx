import { useQuery } from '@tanstack/react-query'
import { Compass } from 'lucide-react'
import { useState } from 'react'
import { useTranslation } from 'react-i18next'
import { Link, useNavigate } from 'react-router'
import { PageHeader } from '../../app/pages/PageHeader.tsx'
import { EmptyState } from '../../components/states/EmptyState.tsx'
import { ErrorState } from '../../components/states/ErrorState.tsx'
import { LoadingState } from '../../components/states/LoadingState.tsx'
import { Card } from '../../components/ui/Card.tsx'
import { FilterMenu } from '../../components/ui/FilterMenu.tsx'
import { SearchInput } from '../../components/ui/SearchInput.tsx'
import { Toolbar } from '../../components/ui/Toolbar.tsx'
import { api, ApiError, unwrap } from '../../lib/api.ts'
import { useDocumentTitle } from '../../lib/hooks/useDocumentTitle.ts'
import { useWorkspace } from '../workspaces/workspaceStore.ts'
import { feedKeys } from './feedApi.ts'

/** Discover (Design.md §4.3): topics observed in collected items, labelled as a sample. */
export function DiscoverPage() {
  const { t } = useTranslation()
  useDocumentTitle(t('nav.modules.discover.label'))
  const navigate = useNavigate()
  const { active } = useWorkspace()
  const [days, setDays] = useState<7 | 30>(7)
  const topics = useQuery({
    queryKey: feedKeys.topics(active.id, days),
    queryFn: async () =>
      unwrap(
        await api.GET('/workspaces/{workspaceId}/discover/topics', {
          params: { path: { workspaceId: active.id }, query: { days } },
        }),
      ),
  })

  return (
    <div className="page-frame page-frame-narrow">
      <PageHeader title={t('nav.modules.discover.label')} description={t('discover.description')} />
      <Toolbar
        label={t('discover.topics')}
        end={
          <FilterMenu
            label={t('discover.period')}
            value={String(days)}
            onChange={(value) => setDays(value === '30' ? 30 : 7)}
            options={[
              { value: '7', label: t('feed.lastWeek') },
              { value: '30', label: t('feed.lastMonth') },
            ]}
          />
        }
      >
        <SearchInput
          label={t('discover.search')}
          clearLabel={t('feed.clearSearch')}
          value=""
          onCommit={(q) => {
            if (q) void navigate(`/social-hub?q=${encodeURIComponent(q)}`)
          }}
          className="sm:w-96"
        />
      </Toolbar>
      <p className="mb-4 text-xs text-fg-subtle">{t('discover.coverageNote')}</p>
      <Card title={t('discover.topics')}>
        {topics.isPending && <LoadingState />}
        {topics.isError && (
          <ErrorState
            requestId={topics.error instanceof ApiError ? topics.error.requestId : undefined}
            onRetry={() => void topics.refetch()}
          />
        )}
        {topics.data && topics.data.data.length === 0 && (
          <EmptyState
            headingLevel={3}
            icon={Compass}
            title={t('discover.emptyTitle')}
            body={t('discover.emptyBody')}
          />
        )}
        {topics.data && topics.data.data.length > 0 && (
          <>
            <p className="mb-2 text-xs text-fg-subtle">
              {t('discover.sample', {
                items: topics.data.meta.items_examined,
                sources: t('discover.sources', { count: topics.data.meta.sources }),
                days: topics.data.meta.days,
              })}
            </p>
            <ul className="-mb-2 flex flex-col divide-y divide-border">
              {topics.data.data.map((row) => (
                <li key={row.topic}>
                  <Link
                    to={`/social-hub?q=${encodeURIComponent(row.topic)}`}
                    className="flex items-center justify-between gap-3 py-2.5 text-[13px] hover:text-accent"
                  >
                    <span className="font-medium">#{row.topic}</span>
                    <span className="text-xs text-fg-subtle tabular">
                      {t('discover.posts', { count: row.items })} ·{' '}
                      {t('discover.sources', { count: row.sources })}
                    </span>
                  </Link>
                </li>
              ))}
            </ul>
          </>
        )}
      </Card>
    </div>
  )
}
