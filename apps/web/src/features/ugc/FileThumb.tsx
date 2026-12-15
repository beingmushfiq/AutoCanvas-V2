import { FileText, Image as ImageIcon, Video } from 'lucide-react'
import { useState } from 'react'
import { useTranslation } from 'react-i18next'
import type { UgcFile } from './ugcApi.ts'

/** A small preview: the image thumbnail, or an icon for videos and documents. */
export function FileThumb({ file }: { file: UgcFile | null }) {
  const { t } = useTranslation()
  if (file?.thumbnail_url)
    return (
      <img
        src={file.thumbnail_url}
        alt=""
        className="size-16 shrink-0 rounded-control object-cover"
      />
    )
  const Icon = file?.mime_type?.startsWith('video/')
    ? Video
    : file?.mime_type?.startsWith('image/')
      ? ImageIcon
      : FileText
  return (
    <span
      className="flex size-16 shrink-0 items-center justify-center rounded-control bg-surface-muted"
      title={file?.status === 'processing' ? t('ugc.checking') : undefined}
    >
      <Icon aria-hidden className="size-5 text-fg-muted" />
    </span>
  )
}

/** Picks a file and uploads it, reporting progress; calls onUploaded with the file id. */
export function FilePicker({
  label,
  accept,
  upload,
  onUploaded,
}: {
  label: string
  accept: string
  upload: (file: File, progress: (f: number) => void) => Promise<string>
  onUploaded: (id: string, name: string) => void
}) {
  const { t } = useTranslation()
  const [state, setState] = useState<{
    progress: number
    name: string
    error: string | null
  } | null>(null)
  return (
    <div className="flex flex-col gap-1.5">
      <label className="text-sm font-medium">
        {label}
        <input
          type="file"
          accept={accept}
          className="mt-1.5 block w-full text-sm file:me-3 file:rounded-control file:border file:border-border file:bg-surface file:px-3 file:py-1.5 file:text-sm"
          onChange={(e) => {
            const file = e.target.files?.[0]
            if (!file) return
            setState({ progress: 0, name: file.name, error: null })
            upload(file, (progress) => setState({ progress, name: file.name, error: null }))
              .then((id) => {
                setState({ progress: 1, name: file.name, error: null })
                onUploaded(id, file.name)
              })
              .catch((err: unknown) =>
                setState({
                  progress: 0,
                  name: file.name,
                  error: err instanceof Error ? err.message : t('states.errorTitle'),
                }),
              )
          }}
        />
      </label>
      {state && !state.error && (
        <p className="text-xs text-fg-muted" aria-live="polite">
          {state.progress < 1
            ? t('ugc.uploading', { percent: Math.round(state.progress * 100) })
            : t('ugc.uploaded', { name: state.name })}
        </p>
      )}
      {state?.error && <p className="text-xs text-danger">{state.error}</p>}
    </div>
  )
}
