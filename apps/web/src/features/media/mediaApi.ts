import { useInfiniteQuery } from '@tanstack/react-query'
import type { components } from '@autocanvas/api-client'
import { api, unwrap } from '../../lib/api.ts'

export type MediaAsset = components['schemas']['MediaAsset']

export const mediaKeys = {
  all: (workspaceId: string) => ['workspaces', workspaceId, 'media'] as const,
  list: (workspaceId: string, brandId: string | null) =>
    ['workspaces', workspaceId, 'media', brandId ?? 'all'] as const,
}

export const ALLOWED_TYPES = ['image/jpeg', 'image/png', 'image/webp', 'image/gif'] as const
export type AllowedType = (typeof ALLOWED_TYPES)[number]

export function isAllowedType(type: string): type is AllowedType {
  return (ALLOWED_TYPES as readonly string[]).includes(type)
}

/** Lists the library newest first; polls while uploads are still being processed. */
export function useMediaList(workspaceId: string, brandId: string | null) {
  return useInfiniteQuery({
    queryKey: mediaKeys.list(workspaceId, brandId),
    initialPageParam: undefined as string | undefined,
    queryFn: async ({ pageParam }) =>
      unwrap(
        await api.GET('/workspaces/{workspaceId}/media', {
          params: {
            path: { workspaceId },
            query: { cursor: pageParam, brand_id: brandId ?? undefined },
          },
        }),
      ),
    getNextPageParam: (last) => last.meta.next_cursor ?? undefined,
    refetchInterval: (query) =>
      query.state.data?.pages.some((p) =>
        p.data.some((a) => a.status === 'pending' || a.status === 'processing'),
      )
        ? 2000
        : false,
  })
}

export function formatBytes(bytes: number, locale: string): string {
  const units = ['B', 'KB', 'MB', 'GB']
  let value = bytes
  let unit = 0
  while (value >= 1024 && unit < units.length - 1) {
    value /= 1024
    unit++
  }
  return `${new Intl.NumberFormat(locale, { maximumFractionDigits: unit === 0 ? 0 : 1 }).format(value)} ${units[unit]}`
}
