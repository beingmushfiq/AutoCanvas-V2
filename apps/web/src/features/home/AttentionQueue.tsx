import { useQuery } from '@tanstack/react-query'
import { BellRing } from 'lucide-react'
import { useTranslation } from 'react-i18next'
import { Link } from 'react-router'
import { EmptyState } from '../../components/states/EmptyState.tsx'
import { Card } from '../../components/ui/Card.tsx'
import { Skeleton } from '../../components/ui/Skeleton.tsx'
import { api, unwrap } from '../../lib/api.ts'
import { contentKeys } from '../content/contentApi.ts'
import { useWorkspace } from '../workspaces/workspaceStore.ts'

/** Real counts from the API; nothing here is estimated (Design.md §4.1). */
export function AttentionQueue() {
  const { t, i18n } = useTranslation()
  const { active } = useWorkspace()
  const query = useQuery({
    queryKey: contentKeys.overview(active.id),
    queryFn: async () =>
      unwrap(
        await api.GET('/workspaces/{workspaceId}/overview', {
          params: { path: { workspaceId: active.id } },
        }),
      ).data,
    refetchInterval: 60_000,
  })
  const o = query.data
  const items = o
    ? [
        { key: 'failed' as const, count: o.failed_destinations, to: '/calendar' },
        { key: 'unresolved' as const, count: o.unresolved_destinations, to: '/calendar' },
        { key: 'review' as const, count: o.awaiting_approval, to: '/library?tab=posts' },
        {
          key: 'reauth' as const,
          count: o.connections_needing_reauthorization,
          to: '/settings?tab=connections',
        },
        { key: 'inbox' as const, count: o.unread_conversations ?? 0, to: '/inbox' },
      ].filter((i) => i.count > 0)
    : []

  return (
    <>
      <Card title={t('home.attention')}>
        {query.isPending && <Skeleton className="h-16" />}
        {query.isError && <p className="text-sm text-fg-muted">{t('home.attentionError')}</p>}
        {o && items.length === 0 && (
          <EmptyState
            headingLevel={3}
            icon={BellRing}
            title={t('home.attentionEmptyTitle')}
            body={t('home.attentionEmptyBody')}
          />
        )}
        {items.length > 0 && (
          <ul className="flex flex-col divide-y divide-border">
            {items.map((i) => (
              <li key={i.key}>
                <Link
                  to={i.to}
                  className="flex items-center justify-between gap-3 py-2.5 text-sm hover:text-accent"
                >
                  {t(`home.queue.${i.key}`, { count: i.count })}
                  <span aria-hidden className="tabular font-semibold">
                    {i.count}
                  </span>
                </Link>
              </li>
            ))}
          </ul>
        )}
      </Card>
      {o && o.upcoming.length > 0 && (
        <Card title={t('home.upcoming')}>
          <ul className="flex flex-col gap-2 text-sm">
            {o.upcoming.map((e) => (
              <li key={e.destination_id}>
                <Link to={`/content/${e.content_id}`} className="hover:text-accent">
                  <span className="tabular text-fg-muted">
                    {new Date(e.scheduled_at).toLocaleString(i18n.language, {
                      dateStyle: 'medium',
                      timeStyle: 'short',
                    })}
                  </span>{' '}
                  · <span className="font-medium">{e.title}</span> · {e.account_name}
                </Link>
              </li>
            ))}
          </ul>
        </Card>
      )}
    </>
  )
}
