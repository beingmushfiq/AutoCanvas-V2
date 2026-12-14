import { useQuery } from '@tanstack/react-query'
import { useTranslation } from 'react-i18next'
import { LoadingState } from '../../components/states/LoadingState.tsx'
import { Dialog } from '../../components/ui/Dialog.tsx'
import { FormAlert } from '../../components/ui/FormAlert.tsx'
import { api, unwrap } from '../../lib/api.ts'
import { useWorkspace } from '../workspaces/workspaceStore.ts'
import { feedKeys, type FeedItem } from './feedApi.ts'

/** "Why am I seeing this?": reasons from recorded evidence, plus the ranking inputs. */
export function ExplanationDialog({
  item,
  onClose,
}: {
  item: FeedItem | null
  onClose: () => void
}) {
  const { t } = useTranslation()
  const { active } = useWorkspace()
  const query = useQuery({
    queryKey: feedKeys.explanation(active.id, item?.id ?? ''),
    enabled: item !== null,
    queryFn: async () =>
      unwrap(
        await api.GET('/workspaces/{workspaceId}/feed/{feedItemId}/explanation', {
          params: { path: { workspaceId: active.id, feedItemId: item?.id ?? '' } },
        }),
      ).data,
  })

  return (
    <Dialog
      open={item !== null}
      onOpenChange={(open) => !open && onClose()}
      title={t('feed.why')}
      description={item?.title ?? undefined}
    >
      {query.isPending && <LoadingState />}
      <FormAlert error={query.error} />
      {query.data && (
        <div className="flex flex-col gap-4">
          {!query.data.sufficient_evidence && (
            <p className="text-sm text-fg-muted">{t('feed.explain.insufficient')}</p>
          )}
          <ul className="flex list-disc flex-col gap-1.5 ps-5 text-sm">
            {query.data.reasons.map((reason) => (
              <li key={reason}>{reason}</li>
            ))}
          </ul>
          <div>
            <h3 className="mb-2 text-sm font-semibold">
              {t('feed.explain.inputs', { version: query.data.ranking_version })}
            </h3>
            <dl className="flex flex-col gap-2">
              {query.data.features.map((f) => (
                <div
                  key={f.key}
                  className="grid grid-cols-[8rem_1fr_6rem] items-center gap-2 text-sm"
                >
                  <dt>{t(`feed.explain.feature.${f.key}`)}</dt>
                  <dd className="h-2 overflow-hidden rounded-full bg-surface-muted" aria-hidden>
                    <span
                      className="block h-full rounded-full bg-accent"
                      style={{ width: `${Math.round(f.value * 100)}%` }}
                    />
                  </dd>
                  <dd className="text-end text-xs text-fg-muted tabular">
                    {/* Source feedback is centred: 50% means no feedback either way. */}
                    {f.key === 'affinity' ? (
                      t(
                        f.value > 0.5
                          ? 'feed.explain.affinityUp'
                          : f.value < 0.5
                            ? 'feed.explain.affinityDown'
                            : 'feed.explain.affinityNone',
                      )
                    ) : (
                      <>
                        <span className="sr-only">
                          {t('feed.explain.valueOf', { value: Math.round(f.value * 100) })}
                        </span>
                        <span aria-hidden>{Math.round(f.value * 100)}%</span>
                      </>
                    )}
                  </dd>
                </div>
              ))}
            </dl>
            <p className="mt-2 text-xs text-fg-muted">
              {t('feed.explain.weights', {
                weights: query.data.features
                  .map(
                    (f) => `${t(`feed.explain.feature.${f.key}`)} ${Math.round(f.weight * 100)}%`,
                  )
                  .join(', '),
              })}
            </p>
          </div>
        </div>
      )}
    </Dialog>
  )
}
