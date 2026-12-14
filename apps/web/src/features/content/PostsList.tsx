import { FileText } from 'lucide-react'
import { useTranslation } from 'react-i18next'
import { Link } from 'react-router'
import { EmptyState } from '../../components/states/EmptyState.tsx'
import { ErrorState } from '../../components/states/ErrorState.tsx'
import { LoadingState } from '../../components/states/LoadingState.tsx'
import { Button } from '../../components/ui/Button.tsx'
import { ApiError } from '../../lib/api.ts'
import { useActiveBrand } from '../brands/activeBrand.ts'
import { useWorkspace } from '../workspaces/workspaceStore.ts'
import { useContentList } from './contentApi.ts'
import { ContentStatusBadge } from './ContentStatusBadge.tsx'

export function PostsList() {
  const { t, i18n } = useTranslation()
  const { active, can } = useWorkspace()
  const { active: brand } = useActiveBrand()
  const list = useContentList(active.id, brand?.id ?? null)

  if (list.isPending) return <LoadingState />
  if (list.isError)
    return (
      <ErrorState
        requestId={list.error instanceof ApiError ? list.error.requestId : undefined}
        onRetry={() => void list.refetch()}
      />
    )
  if (list.data.data.length === 0) {
    return (
      <EmptyState
        icon={FileText}
        title={t('content.emptyTitle')}
        body={t('content.emptyBody')}
        action={
          can('content.create') ? (
            <Button asChild variant="primary">
              <Link to="/content/new">{t('content.create')}</Link>
            </Button>
          ) : undefined
        }
      />
    )
  }
  return (
    <ul className="flex flex-col divide-y divide-border rounded-card border border-border bg-surface">
      {list.data.data.map((item) => (
        <li key={item.id}>
          <Link
            to={`/content/${item.id}`}
            className="flex flex-col gap-1 px-4 py-3 hover:bg-surface-muted sm:flex-row sm:items-center sm:justify-between sm:gap-4"
          >
            <span className="flex min-w-0 flex-col">
              <span className="truncate font-medium">{item.title}</span>
              <span className="truncate text-sm text-fg-muted">
                {item.text_preview || t('content.noText')}
              </span>
            </span>
            <span className="flex shrink-0 flex-col items-start gap-0.5 sm:items-end">
              <ContentStatusBadge status={item.status} />
              <span className="text-xs text-fg-muted tabular">
                {item.next_scheduled_at
                  ? t('content.nextAt', {
                      time: new Date(item.next_scheduled_at).toLocaleString(i18n.language, {
                        dateStyle: 'medium',
                        timeStyle: 'short',
                      }),
                    })
                  : t('content.accounts', { count: item.destination_count })}
              </span>
            </span>
          </Link>
        </li>
      ))}
    </ul>
  )
}
