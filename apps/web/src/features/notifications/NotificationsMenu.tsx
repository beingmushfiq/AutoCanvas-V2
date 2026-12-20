import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { Bell, BellOff } from 'lucide-react'
import { Popover } from 'radix-ui'
import type { TFunction } from 'i18next'
import { useTranslation } from 'react-i18next'
import { Link } from 'react-router'
import type { components } from '@autocanvas/api-client'
import { EmptyState } from '../../components/states/EmptyState.tsx'
import { LoadingState } from '../../components/states/LoadingState.tsx'
import { Button } from '../../components/ui/Button.tsx'
import { api, unwrap } from '../../lib/api.ts'
import { cn } from '../../lib/cn.ts'

type AppNotification = components['schemas']['Notification']
const queryKey = ['notifications'] as const

function describe(n: AppNotification, t: TFunction): string {
  const d = n.data as Record<string, string>
  switch (n.type) {
    case 'workspace.invited':
      return t('notifications.invited', { inviter: d.inviter_name, workspace: d.workspace_name })
    case 'connection.needs_reauthorization':
      return t('notifications.needsReauth', {
        connection: d.connection_name,
        workspace: d.workspace_name,
      })
    case 'workspace.invitation_accepted':
      return t('notifications.accepted', { member: d.member_name, workspace: d.workspace_name })
    case 'content.review_requested':
      return t('notifications.reviewRequested', { actor: d.actor_name, title: d.title })
    case 'content.approved':
      return t('notifications.contentApproved', { actor: d.actor_name, title: d.title })
    case 'content.changes_requested':
      return t('notifications.changesRequested', { actor: d.actor_name, title: d.title })
    case 'content.mentioned':
      return t('notifications.mentioned', { actor: d.actor_name, title: d.title })
    case 'inbox.assigned':
      return t('notifications.inboxAssigned', { actor: d.actor_name, author: d.author_name })
    case 'automation.approval_needed':
    case 'automation.message':
      return t('notifications.automationApproval', { message: d.message })
    case 'reviews.update':
      return t('notifications.reviews', { message: d.message })
    case 'website.update':
      return t('notifications.website', { message: d.message })
    case 'whatsapp.handoff':
      return t('notifications.whatsapp', { message: d.message })
    case 'ugc.update':
    case 'ugc.submission':
    case 'ugc.rights_expiring':
      return t('notifications.ugc', { message: d.message })
    case 'billing.payment_failed':
      return t('notifications.billingProblem', { message: d.message })
    case 'publishing.failed':
      return t('notifications.publishingFailed', { title: d.title })
    default:
      return t('notifications.generic')
  }
}

export function NotificationsMenu() {
  const { t, i18n } = useTranslation()
  const queryClient = useQueryClient()
  const query = useQuery({
    queryKey,
    queryFn: async () => unwrap(await api.GET('/me/notifications')),
    refetchInterval: 60_000,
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

  return (
    <Popover.Root>
      <Popover.Trigger
        aria-label={
          unread > 0 ? t('notifications.labelUnread', { count: unread }) : t('topBar.notifications')
        }
        className="relative inline-flex size-10 items-center justify-center rounded-control text-fg hover:bg-surface-muted"
      >
        <Bell aria-hidden className="size-5" />
        {unread > 0 && (
          <span
            aria-hidden
            className="absolute top-1.5 end-1.5 flex min-w-4 items-center justify-center rounded-full bg-danger px-1 text-[10px] leading-4 font-semibold text-white tabular"
          >
            {unread > 9 ? '9+' : unread}
          </span>
        )}
      </Popover.Trigger>
      <Popover.Portal>
        <Popover.Content
          align="end"
          sideOffset={6}
          aria-label={t('topBar.notifications')}
          className="z-50 w-[min(22rem,calc(100vw-1rem))] rounded-card border border-border bg-surface-raised shadow-float"
        >
          <div className="flex items-center justify-between border-b border-border px-4 py-3">
            <h2 className="text-sm font-semibold">{t('topBar.notifications')}</h2>
            {unread > 0 && (
              <Button
                size="sm"
                variant="ghost"
                loading={readAll.isPending}
                onClick={() => readAll.mutate()}
              >
                {t('notifications.markAllRead')}
              </Button>
            )}
          </div>
          <div className="max-h-96 overflow-y-auto p-2">
            {query.isPending && <LoadingState rows={2} />}
            {query.isSuccess && query.data.data.length === 0 && (
              <EmptyState
                headingLevel={3}
                icon={BellOff}
                title={t('notifications.emptyTitle')}
                body={t('notifications.emptyBody')}
              />
            )}
            <ul className="flex flex-col gap-1">
              {query.data?.data.map((n) => (
                <li key={n.id}>
                  <button
                    type="button"
                    onClick={() => !n.read_at && readOne.mutate(n.id)}
                    className={cn(
                      'flex w-full flex-col gap-0.5 rounded-control px-3 py-2 text-start hover:bg-surface-muted',
                      !n.read_at && 'bg-accent/8',
                    )}
                  >
                    <span className="text-sm text-fg">
                      {!n.read_at && <span className="sr-only">{t('notifications.unread')}: </span>}
                      {describe(n, t)}
                    </span>
                    <span className="text-xs text-fg-muted">
                      {new Date(n.created_at).toLocaleString(i18n.language)}
                    </span>
                  </button>
                </li>
              ))}
            </ul>
          </div>
          <div className="border-t border-border px-4 py-2 text-end">
            <Link to="/notifications" className="text-xs font-medium text-accent hover:underline">
              {t('notifications.viewAll')}
            </Link>
          </div>
        </Popover.Content>
      </Popover.Portal>
    </Popover.Root>
  )
}
