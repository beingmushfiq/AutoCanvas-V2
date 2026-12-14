import { useQueryClient } from '@tanstack/react-query'
import { useState, type FormEvent } from 'react'
import { useTranslation } from 'react-i18next'
import { Button } from '../../components/ui/Button.tsx'
import { Dialog } from '../../components/ui/Dialog.tsx'
import { FormAlert } from '../../components/ui/FormAlert.tsx'
import { NativeSelect } from '../../components/ui/NativeSelect.tsx'
import { StatusBadge } from '../../components/ui/StatusBadge.tsx'
import { TextField } from '../../components/ui/TextField.tsx'
import { api, unwrap } from '../../lib/api.ts'
import { useActiveBrand } from '../brands/activeBrand.ts'
import { useWorkspace } from '../workspaces/workspaceStore.ts'
import { feedKeys, useFeedAction, useFeedSources, type FeedSource } from './feedApi.ts'

const tone = {
  fresh: 'success',
  recent: 'success',
  pending: 'pending',
  stale: 'warning',
  failing: 'danger',
  paused: 'info',
} as const

export function FreshnessBadge({ source }: { source: FeedSource }) {
  const { t } = useTranslation()
  return (
    <StatusBadge tone={tone[source.freshness]}>
      {t(`feed.freshness.${source.freshness}`)}
    </StatusBadge>
  )
}

/** Followed feeds and connected accounts, with freshness and plain-language errors (E07-07). */
export function SourcesDialog({
  open,
  onOpenChange,
}: {
  open: boolean
  onOpenChange: (open: boolean) => void
}) {
  const { t, i18n } = useTranslation()
  const { active, can } = useWorkspace()
  const { brands } = useActiveBrand()
  const sources = useFeedSources(active.id)
  const queryClient = useQueryClient()
  const action = useFeedAction(active.id)
  const add = useFeedAction(active.id)
  const [url, setUrl] = useState('')
  const [brandId, setBrandId] = useState('')
  const [confirming, setConfirming] = useState<string | null>(null)
  const manage = can('brand.manage')
  const sourcePath = (id: string) => ({
    params: { path: { workspaceId: active.id, feedSourceId: id } },
  })

  const submit = (event: FormEvent) => {
    event.preventDefault()
    add.mutate(
      async () =>
        unwrap(
          await api.POST('/workspaces/{workspaceId}/feed-sources', {
            params: { path: { workspaceId: active.id } },
            body: { url, brand_id: brandId || null },
          }),
        ),
      { onSuccess: () => setUrl('') },
    )
  }

  return (
    <Dialog
      open={open}
      onOpenChange={onOpenChange}
      title={t('feed.sources.title')}
      description={t('feed.sources.description')}
      className="w-[min(40rem,calc(100vw-2rem))]"
    >
      <div className="flex flex-col gap-5">
        {manage ? (
          <form
            onSubmit={submit}
            className="flex flex-col gap-3 rounded-control border border-border p-3"
          >
            <TextField
              label={t('feed.sources.url')}
              hint={t('feed.sources.urlHint')}
              value={url}
              onChange={(e) => setUrl(e.target.value)}
              inputMode="url"
            />
            {brands.length > 0 && (
              <NativeSelect
                label={t('feed.sources.brand')}
                value={brandId}
                onChange={(e) => setBrandId(e.target.value)}
                options={[
                  { value: '', label: t('feed.sources.allBrands') },
                  ...brands.map((b) => ({ value: b.id, label: b.name })),
                ]}
              />
            )}
            <FormAlert error={add.error} />
            <div>
              <Button
                type="submit"
                variant="primary"
                loading={add.isPending}
                unavailableReason={url.trim() === '' ? t('feed.sources.urlRequired') : undefined}
              >
                {t('feed.sources.follow')}
              </Button>
            </div>
          </form>
        ) : (
          <p className="text-sm text-fg-muted">{t('feed.sources.noPermission')}</p>
        )}

        <FormAlert error={action.error} />
        <ul className="flex flex-col divide-y divide-border">
          {sources.data?.length === 0 && (
            <li className="py-3 text-sm text-fg-muted">{t('feed.sources.empty')}</li>
          )}
          {sources.data?.map((s) => (
            <li key={s.id} className="flex flex-col gap-1 py-3">
              <div className="flex flex-wrap items-center justify-between gap-2">
                <span className="font-medium">{s.title}</span>
                <FreshnessBadge source={s} />
              </div>
              <span className="text-xs text-fg-muted">
                {s.kind === 'rss' ? s.url : t('feed.sources.connected')}
                {' · '}
                {t('feed.sources.items', { count: s.items_collected })}
                {s.last_success_at &&
                  ` · ${t('feed.sources.lastSuccess', { time: new Date(s.last_success_at).toLocaleString(i18n.language, { dateStyle: 'medium', timeStyle: 'short' }) })}`}
              </span>
              {s.last_error && s.freshness !== 'fresh' && (
                <span className="text-xs text-danger">{s.last_error}</span>
              )}
              {manage && (
                <div className="flex flex-wrap gap-2 pt-1">
                  {s.status === 'paused' ? (
                    <Button
                      size="sm"
                      onClick={() =>
                        action.mutate(async () =>
                          unwrap(
                            await api.PATCH(
                              '/workspaces/{workspaceId}/feed-sources/{feedSourceId}',
                              { ...sourcePath(s.id), body: { status: 'active' } },
                            ),
                          ),
                        )
                      }
                    >
                      {t('feed.sources.resume')}
                    </Button>
                  ) : (
                    <>
                      <Button
                        size="sm"
                        onClick={() =>
                          action.mutate(
                            async () =>
                              unwrap(
                                await api.POST(
                                  '/workspaces/{workspaceId}/feed-sources/{feedSourceId}/refresh',
                                  sourcePath(s.id),
                                ),
                              ),
                            // The check runs in the background; look again once it has had time to finish.
                            {
                              onSuccess: () =>
                                setTimeout(
                                  () =>
                                    void queryClient
                                      .invalidateQueries({ queryKey: feedKeys.all(active.id) })
                                      .then(() => sources.refetch()),
                                  4000,
                                ),
                            },
                          )
                        }
                      >
                        {t('feed.sources.refresh')}
                      </Button>
                      <Button
                        size="sm"
                        variant="ghost"
                        onClick={() =>
                          action.mutate(async () =>
                            unwrap(
                              await api.PATCH(
                                '/workspaces/{workspaceId}/feed-sources/{feedSourceId}',
                                { ...sourcePath(s.id), body: { status: 'paused' } },
                              ),
                            ),
                          )
                        }
                      >
                        {t('feed.sources.pause')}
                      </Button>
                    </>
                  )}
                  {s.kind === 'rss' && confirming !== s.id && (
                    <Button size="sm" variant="ghost" onClick={() => setConfirming(s.id)}>
                      {t('feed.sources.remove')}
                    </Button>
                  )}
                  {confirming === s.id && (
                    <span
                      role="group"
                      aria-label={t('feed.sources.remove')}
                      className="flex flex-wrap items-center gap-2 text-sm"
                    >
                      {t('feed.sources.confirmRemove', {
                        title: s.title,
                        count: s.items_collected,
                      })}
                      <Button
                        size="sm"
                        variant="danger"
                        onClick={() =>
                          action.mutate(
                            async () =>
                              unwrap(
                                await api.DELETE(
                                  '/workspaces/{workspaceId}/feed-sources/{feedSourceId}',
                                  sourcePath(s.id),
                                ),
                              ),
                            { onSettled: () => setConfirming(null) },
                          )
                        }
                      >
                        {t('feed.sources.removeConfirm')}
                      </Button>
                      <Button size="sm" variant="ghost" onClick={() => setConfirming(null)}>
                        {t('common.cancel')}
                      </Button>
                    </span>
                  )}
                </div>
              )}
            </li>
          ))}
        </ul>
      </div>
    </Dialog>
  )
}
