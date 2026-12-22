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
import { NativeSelect } from '../../components/ui/NativeSelect.tsx'
import { Notice } from '../../components/ui/Notice.tsx'
import { TextField } from '../../components/ui/TextField.tsx'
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
  const [q, setQ] = useState('')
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
    <div className="mx-auto w-full max-w-5xl px-4 py-7 md:px-8 md:py-9">
      <PageHeader
        eyebrow={t('nav.groups.discover')}
        title={t('nav.modules.discover.label')}
        description={t('discover.description')}
      />
      <form
        role="search"
        className="mb-5"
        onSubmit={(e) => {
          e.preventDefault()
          if (q.trim()) void navigate(`/social-hub?q=${encodeURIComponent(q.trim())}`)
        }}
      >
        <TextField
          label={t('discover.search')}
          hint={t('discover.searchHint')}
          type="search"
          value={q}
          onChange={(e) => setQ(e.target.value)}
        />
      </form>
      <div className="mb-5">
        <Notice>{t('discover.coverageNote')}</Notice>
      </div>
      <Card
        title={t('discover.topics')}
        actions={
          <div className="w-36">
            <NativeSelect
              label={t('discover.period')}
              value={String(days)}
              onChange={(e) => setDays(e.target.value === '30' ? 30 : 7)}
              options={[
                { value: '7', label: t('feed.lastWeek') },
                { value: '30', label: t('feed.lastMonth') },
              ]}
            />
          </div>
        }
      >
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
            <p className="mb-3 text-sm text-fg-muted">
              {t('discover.sample', {
                items: topics.data.meta.items_examined,
                sources: t('discover.sources', { count: topics.data.meta.sources }),
                days: topics.data.meta.days,
              })}
            </p>
            <ul className="flex flex-col divide-y divide-border">
              {topics.data.data.map((row) => (
                <li key={row.topic}>
                  <Link
                    to={`/social-hub?q=${encodeURIComponent(row.topic)}`}
                    className="flex items-center justify-between gap-3 py-2 text-sm hover:text-accent"
                  >
                    <span className="font-medium">#{row.topic}</span>
                    <span className="text-fg-muted tabular">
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
