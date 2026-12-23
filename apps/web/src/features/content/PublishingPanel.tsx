import { useMutation, useQueryClient } from '@tanstack/react-query'
import { ExternalLink } from 'lucide-react'
import { useState } from 'react'
import { useTranslation } from 'react-i18next'
import { Button } from '../../components/ui/Button.tsx'
import { Card } from '../../components/ui/Card.tsx'
import { Dialog } from '../../components/ui/Dialog.tsx'
import { FormAlert } from '../../components/ui/FormAlert.tsx'
import { NativeSelect } from '../../components/ui/NativeSelect.tsx'
import { TextArea } from '../../components/ui/TextArea.tsx'
import { TextField } from '../../components/ui/TextField.tsx'
import { api, unwrap } from '../../lib/api.ts'
import { cn } from '../../lib/cn.ts'
import { useSignedInUser } from '../auth/session.ts'
import { usePeople } from '../inbox/inboxApi.ts'
import { formatInZone, utcToZonedLocal, zonedToUtc } from '../../lib/timezones.ts'
import { useWorkspace } from '../workspaces/workspaceStore.ts'
import { contentKeys, type ContentItem } from './contentApi.ts'
import { DestinationStatusBadge } from './ContentStatusBadge.tsx'

const zones: string[] = (() => {
  try {
    return Intl.supportedValuesOf('timeZone')
  } catch {
    return ['UTC']
  }
})()

function useContentAction(item: ContentItem) {
  const { active } = useWorkspace()
  const queryClient = useQueryClient()
  return useMutation({
    mutationFn: async (run: () => Promise<unknown>) => run(),
    onSettled: () =>
      Promise.all([
        queryClient.invalidateQueries({ queryKey: contentKeys.detail(active.id, item.id) }),
        queryClient.invalidateQueries({ queryKey: contentKeys.all(active.id) }),
        queryClient.invalidateQueries({ queryKey: contentKeys.overview(active.id) }),
      ]),
  })
}

/** Review: submit, approve or request changes. Approval binds to the version shown. */
export function ReviewPanel({ item, dirty }: { item: ContentItem; dirty: boolean }) {
  const { t } = useTranslation()
  const me = useSignedInUser()
  const [reviewer, setReviewer] = useState('')
  const { active, can } = useWorkspace()
  const people = usePeople(active.id)
  const action = useContentAction(item)
  const [comment, setComment] = useState('')
  const path = { params: { path: { workspaceId: active.id, contentId: item.id } } }
  const version = { version_id: item.current_version.id }
  const blockers = item.current_version.destinations.some((d) =>
    d.issues.some((i) => i.severity === 'error'),
  )
  const reason = dirty
    ? t('content.review.saveFirst')
    : blockers
      ? t('content.review.fixFirst')
      : undefined
  const waiting = ['draft', 'in_review', 'changes_requested'].includes(item.status)

  return (
    <Card title={t('content.review.title')}>
      <div className="flex flex-col gap-3">
        <FormAlert error={action.error} />
        {item.status === 'in_review' && (
          <p className="text-sm text-fg-muted">
            {t('content.review.waiting', { version: item.current_version.version_number })}
          </p>
        )}
        {['draft', 'changes_requested'].includes(item.status) && item.permissions.submit && (
          <NativeSelect
            label={t('content.review.reviewer')}
            value={reviewer}
            onChange={(e) => setReviewer(e.target.value)}
            options={[
              { value: '', label: t('content.review.anyApprover') },
              ...(people.data ?? [])
                .filter((p) => p.can_approve && p.id !== me.id)
                .map((p) => ({ value: p.id, label: p.name })),
            ]}
          />
        )}
        <div className="flex flex-wrap gap-2 empty:hidden">
          {['draft', 'changes_requested'].includes(item.status) && (
            <Button
              unavailableReason={
                reason ?? (item.permissions.submit ? undefined : t('content.review.noPermission'))
              }
              loading={action.isPending}
              onClick={() =>
                action.mutate(async () =>
                  unwrap(
                    await api.POST('/workspaces/{workspaceId}/content/{contentId}/submit-review', {
                      ...path,
                      body: { ...version, reviewer_id: reviewer || null },
                    }),
                  ),
                )
              }
            >
              {t('content.review.submit')}
            </Button>
          )}
          {waiting && (
            <Button
              variant="primary"
              unavailableReason={
                reason ?? (item.permissions.approve ? undefined : t('content.review.cannotApprove'))
              }
              loading={action.isPending}
              onClick={() =>
                action.mutate(async () =>
                  unwrap(
                    await api.POST('/workspaces/{workspaceId}/content/{contentId}/approve', {
                      ...path,
                      body: { ...version, comment: comment || undefined },
                    }),
                  ),
                )
              }
            >
              {t('content.review.approve', { version: item.current_version.version_number })}
            </Button>
          )}
        </div>
        {['in_review', 'approved'].includes(item.status) && can('content.approve') && (
          <div className={cn('flex flex-col gap-2', waiting && 'border-t border-border pt-3')}>
            <TextArea
              label={t('content.review.comment')}
              rows={2}
              value={comment}
              onChange={(e) => setComment(e.target.value)}
            />
            <div>
              <Button
                size="sm"
                unavailableReason={
                  comment.trim() === '' ? t('content.review.commentRequired') : undefined
                }
                loading={action.isPending}
                onClick={() =>
                  action.mutate(async () =>
                    unwrap(
                      await api.POST(
                        '/workspaces/{workspaceId}/content/{contentId}/request-changes',
                        { ...path, body: { ...version, comment } },
                      ),
                    ),
                  )
                }
              >
                {t('content.review.requestChanges')}
              </Button>
            </div>
          </div>
        )}
        {item.approvals.length > 0 && (
          <ul className="flex flex-col gap-2 border-t border-border pt-3 text-sm">
            {item.approvals.map((a) => (
              <li key={a.id}>
                <span className="font-medium">
                  {t(`content.approvalStatus.${a.status}`, { version: a.version_number })}
                </span>
                {a.reviewer && <span className="text-fg-muted"> · {a.reviewer}</span>}
                {a.comment && <p className="mt-0.5 text-fg-muted">“{a.comment}”</p>}
              </li>
            ))}
          </ul>
        )}
      </div>
    </Card>
  )
}

/** Scheduling in a chosen time zone, publish-now with explicit confirmation, and live outcomes. */
export function PublishingPanel({
  item,
  defaultTimezone,
}: {
  item: ContentItem
  defaultTimezone: string
}) {
  const { t, i18n } = useTranslation()
  const { active } = useWorkspace()
  const action = useContentAction(item)
  // Rescheduling starts from the current schedule; a new schedule from an hour from now.
  const scheduled = item.destinations.find((d) => d.status === 'scheduled')
  const [tz, setTz] = useState(scheduled?.timezone ?? defaultTimezone)
  const [local, setLocal] = useState(() =>
    scheduled
      ? utcToZonedLocal(new Date(scheduled.scheduled_at), scheduled.timezone)
      : utcToZonedLocal(new Date(Date.now() + 60 * 60 * 1000), defaultTimezone),
  )
  const [confirmNow, setConfirmNow] = useState(false)
  const path = { params: { path: { workspaceId: active.id, contentId: item.id } } }
  const utc = zonedToUtc(local, tz)
  // The browser list omits some valid zones (e.g. UTC); always offer the current one.
  const zoneOptions = zones.includes(tz) ? zones : [tz, ...zones]
  const accounts = item.current_version.destinations
  const canSchedule = item.permissions.schedule
  const pending = item.destinations.some((d) => d.status === 'scheduled')

  const schedule = (body: { publish_now: true } | { scheduled_local: string; timezone: string }) =>
    action.mutate(
      async () =>
        unwrap(
          await api.POST('/workspaces/{workspaceId}/content/{contentId}/schedule', {
            ...path,
            body: { version_id: item.current_version.id, ...body },
          }),
        ),
      {
        onSuccess: () => setConfirmNow(false),
      },
    )

  return (
    <Card title={t('content.publish.title')}>
      <div className="flex flex-col gap-4">
        <FormAlert error={action.error} />
        {!canSchedule && ['draft', 'in_review', 'changes_requested'].includes(item.status) && (
          <p className="text-sm text-fg-muted">{t('content.publish.approveFirst')}</p>
        )}
        {!canSchedule && ['approved', 'scheduled'].includes(item.status) && (
          <p className="text-sm text-fg-muted">{t('content.publish.noPermission')}</p>
        )}
        {canSchedule && (
          <>
            <div className="grid gap-3">
              <TextField
                label={t('content.publish.when')}
                type="datetime-local"
                value={local}
                onChange={(e) => setLocal(e.target.value)}
              />
              <NativeSelect
                label={t('settings.timezone')}
                value={tz}
                onChange={(e) => setTz(e.target.value)}
                options={zoneOptions.map((z) => ({ value: z, label: z }))}
              />
            </div>
            {utc && (
              <p className="text-xs text-fg-muted tabular">
                {t('content.publish.utcPreview', {
                  utc: utc.toISOString().slice(0, 16).replace('T', ' '),
                })}
              </p>
            )}
            <div className="flex flex-wrap gap-2">
              <Button
                variant="primary"
                loading={action.isPending}
                onClick={() => schedule({ scheduled_local: local, timezone: tz })}
              >
                {pending ? t('content.publish.reschedule') : t('content.publish.schedule')}
              </Button>
              <Button onClick={() => setConfirmNow(true)}>{t('content.publish.now')}</Button>
              {pending && (
                <Button
                  variant="ghost"
                  loading={action.isPending}
                  onClick={() =>
                    action.mutate(async () =>
                      unwrap(
                        await api.POST(
                          '/workspaces/{workspaceId}/content/{contentId}/cancel-schedule',
                          path,
                        ),
                      ),
                    )
                  }
                >
                  {t('content.publish.cancel')}
                </Button>
              )}
            </div>
          </>
        )}

        {item.destinations.length > 0 && (
          <ul className="flex flex-col divide-y divide-border border-t border-border">
            {item.destinations.map((d) => (
              <li key={d.id} className="flex flex-col gap-1 py-3 text-sm">
                <div className="flex flex-wrap items-center justify-between gap-2">
                  <span className="font-medium">{d.account_name}</span>
                  <DestinationStatusBadge status={d.status} />
                </div>
                <span className="text-xs text-fg-muted">
                  {d.published_at
                    ? t('content.publish.publishedAt', {
                        time: formatInZone(d.published_at, d.timezone, i18n.language),
                        zone: d.timezone,
                      })
                    : t('content.publish.scheduledFor', {
                        time: formatInZone(d.scheduled_at, d.timezone, i18n.language),
                        zone: d.timezone,
                      })}
                  {d.version_number !== item.current_version.version_number &&
                    ` · ${t('content.publish.olderVersion', { version: d.version_number })}`}
                </span>
                {d.last_error && d.status !== 'published' && (
                  <span className="text-xs text-danger">{d.last_error}</span>
                )}
                <div className="flex flex-wrap gap-2">
                  {d.provider_url && (
                    <a
                      href={d.provider_url}
                      target="_blank"
                      rel="noreferrer noopener"
                      className="inline-flex items-center gap-1 text-xs font-medium text-accent hover:underline"
                    >
                      {t('content.publish.viewPost')}{' '}
                      <ExternalLink aria-hidden className="size-3" />
                    </a>
                  )}
                  {d.can_check && (
                    <Button
                      size="sm"
                      loading={action.isPending}
                      onClick={() =>
                        action.mutate(async () =>
                          unwrap(
                            await api.POST(
                              '/workspaces/{workspaceId}/content/{contentId}/destinations/{destinationId}/check',
                              {
                                params: {
                                  path: {
                                    workspaceId: active.id,
                                    contentId: item.id,
                                    destinationId: d.id,
                                  },
                                },
                              },
                            ),
                          ),
                        )
                      }
                    >
                      {t('content.publish.check')}
                    </Button>
                  )}
                  {d.can_retry && (
                    <Button
                      size="sm"
                      loading={action.isPending}
                      onClick={() =>
                        action.mutate(async () =>
                          unwrap(
                            await api.POST(
                              '/workspaces/{workspaceId}/content/{contentId}/destinations/{destinationId}/retry',
                              {
                                params: {
                                  path: {
                                    workspaceId: active.id,
                                    contentId: item.id,
                                    destinationId: d.id,
                                  },
                                },
                              },
                            ),
                          ),
                        )
                      }
                    >
                      {t('content.publish.retry')}
                    </Button>
                  )}
                </div>
              </li>
            ))}
          </ul>
        )}
      </div>

      <Dialog
        open={confirmNow}
        onOpenChange={setConfirmNow}
        title={t('content.publish.confirmTitle', { count: accounts.length })}
        description={t('content.publish.confirmBody')}
        footer={
          <>
            <Button variant="ghost" onClick={() => setConfirmNow(false)}>
              {t('common.cancel')}
            </Button>
            <Button
              variant="primary"
              loading={action.isPending}
              onClick={() => schedule({ publish_now: true })}
            >
              {t('content.publish.confirm', { count: accounts.length })}
            </Button>
          </>
        }
      >
        <ul className="flex list-disc flex-col gap-1 ps-5 text-sm">
          {accounts.map((a) => (
            <li key={a.social_account_id}>{a.account_name}</li>
          ))}
        </ul>
      </Dialog>
    </Card>
  )
}
