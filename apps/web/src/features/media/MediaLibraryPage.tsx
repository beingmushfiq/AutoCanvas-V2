import { CircleAlert, ImagePlus, Images, Loader, UploadCloud } from 'lucide-react'
import { useRef, useState, type DragEvent } from 'react'
import { useTranslation } from 'react-i18next'
import { PageHeader } from '../../app/pages/PageHeader.tsx'
import { EmptyState } from '../../components/states/EmptyState.tsx'
import { ErrorState } from '../../components/states/ErrorState.tsx'
import { LoadingState } from '../../components/states/LoadingState.tsx'
import { Button } from '../../components/ui/Button.tsx'
import { ApiError } from '../../lib/api.ts'
import { cn } from '../../lib/cn.ts'
import { useDocumentTitle } from '../../lib/hooks/useDocumentTitle.ts'
import { translateOr } from '../../i18n/dynamic.ts'
import { useActiveBrand } from '../brands/activeBrand.ts'
import { useWorkspace } from '../workspaces/workspaceStore.ts'
import { MediaDetailDrawer } from './MediaDetailDrawer.tsx'
import { ALLOWED_TYPES, formatBytes, useMediaList, type MediaAsset } from './mediaApi.ts'
import { useUploads } from './useUploads.ts'

/** Media tab of the Content Library. */
export function MediaLibraryPage({ embedded = false }: { embedded?: boolean }) {
  const { t, i18n } = useTranslation()
  useDocumentTitle(embedded ? null : t('nav.modules.library.label'))
  const { active, can } = useWorkspace()
  const { active: brand } = useActiveBrand()
  const media = useMediaList(active.id, brand?.id ?? null)
  const uploads = useUploads(active.id, brand?.id ?? null, {
    badType: t('media.upload.badType'),
    failed: t('media.upload.failed'),
  })
  const input = useRef<HTMLInputElement>(null)
  const [dragging, setDragging] = useState(false)
  const [selected, setSelected] = useState<MediaAsset | null>(null)
  const canUpload = can('content.create')
  const assets = media.data?.pages.flatMap((p) => p.data) ?? []
  const meta = media.data?.pages[0]?.meta

  const onDrop = (event: DragEvent<HTMLDivElement>) => {
    event.preventDefault()
    setDragging(false)
    if (canUpload) void uploads.upload([...event.dataTransfer.files])
  }

  return (
    <div className={embedded ? undefined : 'mx-auto w-full max-w-6xl px-4 py-6 md:px-8 md:py-8'}>
      <PageHeader
        title={embedded ? '' : t('nav.modules.library.label')}
        description={
          embedded
            ? undefined
            : brand
              ? t('media.descriptionBrand', { brand: brand.name })
              : t('media.description')
        }
        actions={
          canUpload ? (
            <Button
              variant="primary"
              icon={<ImagePlus aria-hidden className="size-4" />}
              onClick={() => input.current?.click()}
            >
              {t('media.upload.button')}
            </Button>
          ) : undefined
        }
      />
      <input
        ref={input}
        type="file"
        multiple
        accept={ALLOWED_TYPES.join(',')}
        className="sr-only"
        tabIndex={-1}
        aria-label={t('media.upload.button')}
        onChange={(e) => {
          void uploads.upload([...(e.target.files ?? [])])
          e.target.value = ''
        }}
      />

      {meta && (
        <p className="mb-4 text-sm text-fg-muted tabular">
          {t('media.usage', {
            used: formatBytes(meta.usage_bytes, i18n.language),
            quota: formatBytes(meta.quota_bytes, i18n.language),
          })}
        </p>
      )}

      {canUpload && (
        <div
          onDragOver={(e) => {
            e.preventDefault()
            setDragging(true)
          }}
          onDragLeave={() => setDragging(false)}
          onDrop={onDrop}
          className={cn(
            'mb-5 flex flex-col items-center gap-1 rounded-card border-2 border-dashed px-4 py-6 text-center text-sm transition-colors',
            dragging ? 'border-accent bg-accent/8' : 'border-border text-fg-muted',
          )}
        >
          <UploadCloud aria-hidden className="size-6" />
          <span>{t('media.upload.drop')}</span>
          <span className="text-xs">{t('media.upload.limits')}</span>
        </div>
      )}

      {uploads.items.length > 0 && (
        <div className="mb-5 rounded-card border border-border bg-surface p-4">
          <div className="mb-2 flex items-center justify-between">
            <h2 className="text-sm font-semibold">{t('media.upload.queue')}</h2>
            <Button size="sm" variant="ghost" onClick={uploads.clearFinished}>
              {t('media.upload.clear')}
            </Button>
          </div>
          <ul className="flex flex-col gap-2">
            {uploads.items.map((item) => (
              <li key={item.key} className="flex flex-col gap-1 text-sm">
                <div className="flex items-center justify-between gap-3">
                  <span className="truncate">{item.name}</span>
                  <span
                    className={cn(
                      'shrink-0 text-xs',
                      item.state === 'error' ? 'text-danger' : 'text-fg-muted',
                    )}
                  >
                    {item.state === 'error'
                      ? item.error
                      : item.state === 'done'
                        ? t('media.upload.sent')
                        : `${Math.round(item.progress * 100)}%`}
                  </span>
                </div>
                {item.state === 'uploading' && (
                  <progress
                    className="h-1.5 w-full accent-(--accent)"
                    value={item.progress}
                    max={1}
                    aria-label={t('media.upload.progress', { name: item.name })}
                  />
                )}
              </li>
            ))}
          </ul>
        </div>
      )}

      {media.isPending && <LoadingState />}
      {media.isError && (
        <ErrorState
          requestId={media.error instanceof ApiError ? media.error.requestId : undefined}
          onRetry={() => void media.refetch()}
        />
      )}
      {media.isSuccess && assets.length === 0 && (
        <EmptyState
          icon={Images}
          title={t('media.emptyTitle')}
          body={canUpload ? t('media.emptyBody') : t('media.emptyBodyReadOnly')}
        />
      )}
      {assets.length > 0 && (
        <ul className="grid grid-cols-2 gap-3 sm:grid-cols-3 lg:grid-cols-5">
          {assets.map((asset) => (
            <li key={asset.id}>
              <button
                type="button"
                onClick={() => setSelected(asset)}
                className="group flex w-full flex-col overflow-hidden rounded-card border border-border bg-surface text-start hover:border-accent/50"
              >
                <span className="flex aspect-square items-center justify-center bg-surface-muted">
                  {asset.status === 'ready' && asset.urls.thumbnail ? (
                    <img
                      src={asset.urls.thumbnail}
                      alt={asset.alt_text || ''}
                      className="size-full object-cover"
                    />
                  ) : asset.status === 'rejected' || asset.status === 'failed' ? (
                    <span className="flex flex-col items-center gap-1 px-2 text-center text-xs text-danger">
                      <CircleAlert aria-hidden className="size-5" />
                      {translateOr(
                        `media.reasons.${asset.failure_reason ?? 'processing_error'}`,
                        t('media.reasons.processing_error'),
                      )}
                    </span>
                  ) : (
                    <span className="flex flex-col items-center gap-1 text-xs text-fg-muted">
                      <Loader aria-hidden className="size-5 animate-spin" />
                      {t('media.processing')}
                    </span>
                  )}
                </span>
                <span className="truncate px-2.5 py-2 text-xs text-fg">{asset.filename}</span>
              </button>
            </li>
          ))}
        </ul>
      )}
      {media.hasNextPage && (
        <div className="mt-4">
          <Button loading={media.isFetchingNextPage} onClick={() => void media.fetchNextPage()}>
            {t('settings.audit.more')}
          </Button>
        </div>
      )}
      <MediaDetailDrawer asset={selected} onOpenChange={(open) => !open && setSelected(null)} />
    </div>
  )
}
