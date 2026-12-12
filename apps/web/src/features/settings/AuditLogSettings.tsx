import { useInfiniteQuery } from '@tanstack/react-query'
import { ScrollText } from 'lucide-react'
import { useTranslation } from 'react-i18next'
import { translateOr } from '../../i18n/dynamic.ts'
import { EmptyState } from '../../components/states/EmptyState.tsx'
import { ErrorState } from '../../components/states/ErrorState.tsx'
import { LoadingState } from '../../components/states/LoadingState.tsx'
import { Button } from '../../components/ui/Button.tsx'
import { Card } from '../../components/ui/Card.tsx'
import { api, ApiError, unwrap } from '../../lib/api.ts'
import { useWorkspace } from '../workspaces/workspaceStore.ts'

/** Read-only, append-only workspace audit trail (requires audit.view). */
export function AuditLogSettings() {
  const { t, i18n } = useTranslation()
  const { active } = useWorkspace()
  const query = useInfiniteQuery({
    queryKey: ['workspaces', active.id, 'audit-events'],
    initialPageParam: undefined as string | undefined,
    queryFn: async ({ pageParam }) =>
      unwrap(
        await api.GET('/workspaces/{workspaceId}/audit-events', {
          params: { path: { workspaceId: active.id }, query: { cursor: pageParam } },
        }),
      ),
    getNextPageParam: (last) => last.meta.next_cursor ?? undefined,
  })
  const events = query.data?.pages.flatMap((page) => page.data) ?? []

  return (
    <Card title={t('settings.audit.title')}>
      <p className="mb-4 text-sm text-fg-muted">{t('settings.audit.body')}</p>
      {query.isPending && <LoadingState />}
      {query.isError && (
        <ErrorState
          requestId={query.error instanceof ApiError ? query.error.requestId : undefined}
          onRetry={() => void query.refetch()}
        />
      )}
      {query.isSuccess && events.length === 0 && (
        <EmptyState headingLevel={3} icon={ScrollText} title={t('settings.audit.empty')} />
      )}
      {events.length > 0 && (
        <div className="-mx-5 overflow-x-auto">
          <table className="w-full min-w-[36rem] text-sm">
            <thead>
              <tr className="border-b border-border text-xs text-fg-muted">
                <th scope="col" className="px-5 py-2 text-start font-medium">
                  {t('settings.audit.when')}
                </th>
                <th scope="col" className="px-3 py-2 text-start font-medium">
                  {t('settings.audit.who')}
                </th>
                <th scope="col" className="px-3 py-2 text-start font-medium">
                  {t('settings.audit.what')}
                </th>
                <th scope="col" className="px-5 py-2 text-start font-medium">
                  {t('settings.audit.reference')}
                </th>
              </tr>
            </thead>
            <tbody>
              {events.map((e) => (
                <tr key={e.id} className="border-b border-border last:border-0">
                  <td className="px-5 py-2.5 whitespace-nowrap text-fg-muted tabular">
                    {new Date(e.occurred_at).toLocaleString(i18n.language)}
                  </td>
                  <td className="px-3 py-2.5">{e.actor?.name ?? t('settings.audit.system')}</td>
                  <td className="px-3 py-2.5">{translateOr(`audit.${e.action}`, e.action)}</td>
                  <td className="px-5 py-2.5 font-mono text-xs text-fg-muted">
                    {e.request_id ?? '—'}
                  </td>
                </tr>
              ))}
            </tbody>
          </table>
        </div>
      )}
      {query.hasNextPage && (
        <div className="mt-4">
          <Button loading={query.isFetchingNextPage} onClick={() => void query.fetchNextPage()}>
            {t('settings.audit.more')}
          </Button>
        </div>
      )}
    </Card>
  )
}
