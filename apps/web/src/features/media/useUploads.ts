import { useQueryClient } from '@tanstack/react-query'
import { useCallback, useState } from 'react'
import { api, ApiError, unwrap } from '../../lib/api.ts'
import { uploadFile } from '../../lib/uploadFile.ts'
import { isAllowedType, mediaKeys } from './mediaApi.ts'

export interface UploadItem {
  key: string
  name: string
  progress: number
  state: 'uploading' | 'done' | 'error'
  error?: string
}

/**
 * Upload pipeline per file: ask the API for a presigned URL (it checks type, size and quota),
 * PUT the bytes straight to storage, then tell the API to inspect them.
 */
export function useUploads(
  workspaceId: string,
  brandId: string | null,
  messages: { badType: string; failed: string },
) {
  const queryClient = useQueryClient()
  const [items, setItems] = useState<UploadItem[]>([])
  const patch = useCallback(
    (key: string, change: Partial<UploadItem>) =>
      setItems((all) => all.map((i) => (i.key === key ? { ...i, ...change } : i))),
    [],
  )

  const upload = useCallback(
    async (files: File[]) => {
      await Promise.all(
        files.map(async (file) => {
          const key = `${file.name}-${file.size}-${Math.random()}`
          setItems((all) => [...all, { key, name: file.name, progress: 0, state: 'uploading' }])
          if (!isAllowedType(file.type)) {
            patch(key, { state: 'error', error: messages.badType })
            return
          }
          try {
            const started = unwrap(
              await api.POST('/workspaces/{workspaceId}/media/uploads', {
                params: { path: { workspaceId } },
                body: {
                  filename: file.name,
                  content_type: file.type,
                  size_bytes: file.size,
                  brand_id: brandId ?? undefined,
                },
              }),
            )
            await uploadFile(started.upload.url, file, started.upload.headers, (progress) =>
              patch(key, { progress }),
            )
            unwrap(
              await api.POST('/workspaces/{workspaceId}/media/{assetId}/complete', {
                params: { path: { workspaceId, assetId: started.data.id } },
              }),
            )
            patch(key, { state: 'done', progress: 1 })
          } catch (error) {
            patch(key, {
              state: 'error',
              error: error instanceof ApiError ? error.message : messages.failed,
            })
          } finally {
            await queryClient.invalidateQueries({ queryKey: mediaKeys.all(workspaceId) })
          }
        }),
      )
    },
    [workspaceId, brandId, queryClient, patch, messages.badType, messages.failed],
  )

  const clearFinished = () => setItems((all) => all.filter((i) => i.state === 'uploading'))
  return { items, upload, clearFinished }
}
