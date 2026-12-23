import { useQuery } from '@tanstack/react-query'
import { CircleCheck } from 'lucide-react'
import { useTranslation } from 'react-i18next'
import { Link } from 'react-router'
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

  // A post going to several accounts at once is one upcoming item.
  const upcoming = new Map<
    string,
    { at: string; contentId: string; title: string; accounts: string[] }
  >()
  for (const e of o?.upcoming ?? []) {
    const key = `${e.content_id}:${e.scheduled_at}`
    const entry = upcoming.get(key)
    if (entry) entry.accounts.push(e.account_name)
    else
      upcoming.set(key, {
        at: e.scheduled_at,
        contentId: e.content_id,
        title: e.title,
        accounts: [e.account_name],
      })
  }

  return (
    <>
      <Card title={t('home.attention')}>
        {query.isPending && <Skeleton className="h-10" />}
        {query.isError && <p className="text-[13px] text-fg-muted">{t('home.attentionError')}</p>}
        {o && items.length === 0 && (
          <p className="flex items-start gap-2.5 text-[13px]">
            <CircleCheck aria-hidden className="mt-0.5 size-4 shrink-0 text-success" />
            <span>
              <span className="font-medium text-fg">{t('home.attentionEmptyTitle')}</span>{' '}
              <span className="text-fg-muted">{t('home.attentionEmptyBody')}</span>
            </span>
          </p>
        )}
        {items.length > 0 && (
          <ul className="-my-2 flex flex-col divide-y divide-border">
            {items.map((i) => (
              <li key={i.key}>
                <Link
                  to={i.to}
                  className="flex items-center justify-between gap-3 py-2.5 text-[13px] text-fg hover:text-accent"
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
      {upcoming.size > 0 && (
        <Card title={t('home.upcoming')}>
          <ul className="-my-2 flex flex-col divide-y divide-border">
            {[...upcoming.values()].map((e) => (
              <li key={`${e.contentId}:${e.at}`}>
                <Link
                  to={`/content/${e.contentId}`}
                  className="flex items-center gap-4 py-2.5 text-[13px] hover:text-accent"
                >
                  <span className="w-36 shrink-0 text-fg-subtle tabular">
                    {new Date(e.at).toLocaleString(i18n.language, {
                      month: 'short',
                      day: 'numeric',
                      hour: 'numeric',
                      minute: '2-digit',
                    })}
                  </span>
                  <span className="min-w-0 flex-1 truncate font-medium text-fg">{e.title}</span>
                  <span className="hidden truncate text-xs text-fg-subtle sm:block">
                    {e.accounts.join(', ')}
                  </span>
                </Link>
              </li>
            ))}
          </ul>
        </Card>
      )}
    </>
  )
}
