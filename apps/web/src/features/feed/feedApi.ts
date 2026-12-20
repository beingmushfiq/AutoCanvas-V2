import { useInfiniteQuery, useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import type { components } from '@autocanvas/api-client'
import { api, unwrap } from '../../lib/api.ts'

export type FeedItem = components['schemas']['FeedItem']
export type FeedSource = components['schemas']['FeedSource']
export type FeedFilters = components['schemas']['FeedFilters']
export type FeedMode = NonNullable<FeedFilters['mode']>
export type FeedbackType = components['schemas']['FeedFeedbackType']

export const feedKeys = {
  all: (ws: string) => ['workspaces', ws, 'feed'] as const,
  list: (ws: string, filters: FeedFilters) => ['workspaces', ws, 'feed', 'list', filters] as const,
  sources: (ws: string) => ['workspaces', ws, 'feed-sources'] as const,
  preferences: (ws: string) => ['workspaces', ws, 'feed', 'preferences'] as const,
  views: (ws: string) => ['workspaces', ws, 'feed', 'views'] as const,
  explanation: (ws: string, id: string) => ['workspaces', ws, 'feed', 'explanation', id] as const,
  topics: (ws: string, days: number) => ['workspaces', ws, 'discover', days] as const,
}

export function useFeed(workspaceId: string, filters: FeedFilters) {
  return useInfiniteQuery({
    queryKey: feedKeys.list(workspaceId, filters),
    initialPageParam: undefined as string | undefined,
    queryFn: async ({ pageParam }) =>
      unwrap(
        await api.GET('/workspaces/{workspaceId}/feed', {
          params: {
            path: { workspaceId },
            query: { ...filters, q: filters.q || undefined, cursor: pageParam },
          },
        }),
      ),
    getNextPageParam: (last) => last.meta.next_cursor ?? undefined,
  })
}

export function useFeedSources(workspaceId: string) {
  return useQuery({
    queryKey: feedKeys.sources(workspaceId),
    queryFn: async () =>
      unwrap(
        await api.GET('/workspaces/{workspaceId}/feed-sources', {
          params: { path: { workspaceId } },
        }),
      ).data,
    // Keep freshness current while a source is still waiting for its first fetch.
    refetchInterval: (q) => (q.state.data?.some((s) => s.freshness === 'pending') ? 5000 : false),
  })
}

export function useFeedViews(workspaceId: string) {
  return useQuery({
    queryKey: feedKeys.views(workspaceId),
    queryFn: async () =>
      unwrap(
        await api.GET('/workspaces/{workspaceId}/feed/views', {
          params: { path: { workspaceId } },
        }),
      ).data,
  })
}

/** Runs an action, then refreshes the feed and sources. */
export function useFeedAction(workspaceId: string) {
  const queryClient = useQueryClient()
  return useMutation({
    mutationFn: async (run: () => Promise<unknown>) => run(),
    onSettled: () =>
      Promise.all([
        queryClient.invalidateQueries({ queryKey: feedKeys.all(workspaceId) }),
        queryClient.invalidateQueries({ queryKey: feedKeys.sources(workspaceId) }),
      ]),
  })
}
