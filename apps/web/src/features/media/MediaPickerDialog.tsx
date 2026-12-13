import { ImageOff } from 'lucide-react'
import { useTranslation } from 'react-i18next'
import { EmptyState } from '../../components/states/EmptyState.tsx'
import { LoadingState } from '../../components/states/LoadingState.tsx'
import { Dialog } from '../../components/ui/Dialog.tsx'
import { useWorkspace } from '../workspaces/workspaceStore.ts'
import { useMediaList, type MediaAsset } from './mediaApi.ts'

/** Choose a ready image from the library (e.g. a brand logo). */
export function MediaPickerDialog({
  open,
  onOpenChange,
  onPick,
  title,
}: {
  open: boolean
  onOpenChange: (open: boolean) => void
  onPick: (asset: MediaAsset) => void
  title: string
}) {
  const { t } = useTranslation()
  const { active } = useWorkspace()
  const media = useMediaList(active.id, null)
  const ready = media.data?.pages.flatMap((p) => p.data).filter((a) => a.status === 'ready') ?? []

  return (
    <Dialog open={open} onOpenChange={onOpenChange} title={title}>
      {media.isPending && <LoadingState />}
      {media.isSuccess && ready.length === 0 && (
        <EmptyState
          headingLevel={3}
          icon={ImageOff}
          title={t('media.picker.empty')}
          body={t('media.picker.emptyBody')}
        />
      )}
      <ul className="grid grid-cols-3 gap-2">
        {ready.map((asset) => (
          <li key={asset.id}>
            <button
              type="button"
              onClick={() => onPick(asset)}
              className="block aspect-square w-full overflow-hidden rounded-control border border-border bg-surface-muted hover:border-accent focus-visible:border-accent"
            >
              <img
                src={asset.urls.thumbnail ?? ''}
                alt={asset.alt_text || asset.filename}
                className="size-full object-cover"
              />
            </button>
          </li>
        ))}
      </ul>
    </Dialog>
  )
}
