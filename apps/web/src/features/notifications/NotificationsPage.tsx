import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { Bell, BellOff, CheckCheck } from 'lucide-react'
import { useState } from 'react'
import { useTranslation } from 'react-i18next'
import { Link } from 'react-router'
import type { components } from '@autocanvas/api-client'
import { PageHeader } from '../../app/pages/PageHeader.tsx'
import { EmptyState } from '../../components/states/EmptyState.tsx'
import { ErrorState } from '../../components/states/ErrorState.tsx'
import { LoadingState } from '../../components/states/LoadingState.tsx'
import { Button } from '../../components/ui/Button.tsx'
import { StatusBadge } from '../../components/ui/StatusBadge.tsx'
import { Tabs } from '../../components/ui/Tabs.tsx'
import { api, ApiError, unwrap } from '../../lib/api.ts'
import { cn } from '../../lib/cn.ts'
import { useDocumentTitle } from '../../lib/hooks/useDocumentTitle.ts'

type AppNotification = components['schemas']['Notification']
type Category = 'all' | 'unread' | 'approvals' | 'messaging' | 'billing' | 'content'

const queryKey = ['notifications'] as const

function categoryOf(type: string): Category[] {
  if (type.startsWith('automation.') || type === 'content.review_requested') return ['approvals']
  if (type.startsWith('inbox.') || type.startsWith('whatsapp.') || type.startsWith('reviews.'))
    return ['messaging']
  if (type.startsWith('billing.')) return ['billing']
  return ['content']
}

function messageOf(n: AppNotification, fallback: string): string {
  const d = n.data as Record<string, string | undefined>
  return d.message ?? d.body ?? d.title ?? fallback
}

function linkOf(n: AppNotification): string | null {
  const d = n.data as Record<string, string | undefined>
  return typeof d.link === 'string' && d.link.startsWith('/') ? d.link : null
}

/** Unified notification center across all enabled services (E18-03). */
export function NotificationsPage() {
  const { t, i18n } = useTranslation()
  useDocumentTitle(t('notifications.centerTitle'))
  const queryClient = useQueryClient()
  const [tab, setTab] = useState<Category>('all')

  const query = useQuery({
    queryKey,
    queryFn: async () => unwrap(await api.GET('/me/notifications')),
    refetchInterval: 30_000,
  })
  const unread = query.data?.meta.unread_count ?? 0

  const readAll = useMutation({
    mutationFn: async () => unwrap(await api.POST('/me/notifications/read-all')),
    onSuccess: () => queryClient.invalidateQueries({ queryKey }),
  })
  const readOne = useMutation({
    mutationFn: async (id: string) =>
      unwrap(
        await api.POST('/me/notifications/{notificationId}/read', {
          params: { path: { notificationId: id } },
        }),
      ),
    onSuccess: () => queryClient.invalidateQueries({ queryKey }),
  })

  const items = query.data?.data ?? []
  const filtered = items.filter((n) => {
    if (tab === 'all') return true
    if (tab === 'unread') return !n.read_at
    return categoryOf(n.type).includes(tab)
  })

  const list = query.isPending ? (
    <LoadingState />
  ) : query.isError ? (
    <ErrorState
      requestId={query.error instanceof ApiError ? query.error.requestId : undefined}
      onRetry={() => void query.refetch()}
    />
  ) : filtered.length === 0 ? (
    <EmptyState
      icon={BellOff}
      title={t('notifications.emptyTitle')}
      body={t('notifications.emptyBody')}
    />
  ) : (
    <ul className="flex flex-col divide-y divide-border rounded-card border border-border bg-surface">
      {filtered.map((n) => {
        const href = linkOf(n)
        return (
          <li
            key={n.id}
            className={cn(
              'flex flex-wrap items-start justify-between gap-3 px-4 py-3',
              !n.read_at && 'bg-accent/6',
            )}
          >
            <div className="min-w-0 flex-1">
              <div className="flex flex-wrap items-center gap-2">
                <Bell aria-hidden className="size-4 shrink-0 text-fg-muted" />
                <p className={cn('text-sm', !n.read_at ? 'font-medium text-fg' : 'text-fg-muted')}>
                  {messageOf(n, t('notifications.generic'))}
                </p>
                {!n.read_at && <StatusBadge tone="info">{t('notifications.unread')}</StatusBadge>}
              </div>
              <p className="mt-1 text-xs text-fg-muted">
                {n.type} · {new Date(n.created_at).toLocaleString(i18n.language)}
              </p>
            </div>
            <div className="flex items-center gap-2">
              {href && (
                <Button asChild size="sm" variant="ghost">
                  <Link to={href}>{t('notifications.open')}</Link>
                </Button>
              )}
              {!n.read_at && (
                <Button
                  size="sm"
                  variant="ghost"
                  loading={readOne.isPending && readOne.variables === n.id}
                  onClick={() => readOne.mutate(n.id)}
                >
                  {t('notifications.markRead')}
                </Button>
              )}
            </div>
          </li>
        )
      })}
    </ul>
  )

  const tabs: Category[] = ['all', 'unread', 'approvals', 'messaging', 'billing', 'content']

  return (
    <div className="mx-auto w-full max-w-5xl px-4 py-6 md:px-8 md:py-8">
      <PageHeader
        title={t('notifications.centerTitle')}
        description={t('notifications.centerDescription')}
        actions={
          unread > 0 ? (
            <Button
              size="sm"
              icon={<CheckCheck aria-hidden className="size-4" />}
              loading={readAll.isPending}
              onClick={() => readAll.mutate()}
            >
              {t('notifications.markAllRead')}
            </Button>
          ) : undefined
        }
      />
      <Tabs
        label={t('notifications.centerTitle')}
        value={tab}
        onValueChange={(v) => setTab(v as Category)}
        tabs={tabs.map((cat) => ({
          value: cat,
          label: t(`notifications.categories.${cat}`),
          content: cat === tab ? list : null,
        }))}
      />
    </div>
  )
}
