import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import type { components } from '@autocanvas/api-client'
import { api, unwrap } from '../../lib/api.ts'

export type GbpOverview = components['schemas']['GbpOverview']
export type GbpLocation = components['schemas']['GbpLocationData']
export type GbpReview = components['schemas']['GbpReviewData']
export type GbpReply = components['schemas']['GbpReplyData']
export type GbpChange = components['schemas']['GbpChangeData']
export type GbpSummary = components['schemas']['GbpReviewSummary']

export const gbpKeys = {
  all: (ws: string) => ['workspaces', ws, 'local-presence'] as const,
  overview: (ws: string) => ['workspaces', ws, 'local-presence', 'overview'] as const,
  location: (ws: string, id: string) =>
    ['workspaces', ws, 'local-presence', 'location', id] as const,
  reviews: (ws: string, filters: ReviewFilters) =>
    ['workspaces', ws, 'local-presence', 'reviews', filters] as const,
  review: (ws: string, id: string) => ['workspaces', ws, 'local-presence', 'review', id] as const,
}

export interface ReviewFilters {
  location: string
  rating: string
  unanswered: boolean
  q: string
}

const ws = (workspaceId: string) => ({ params: { path: { workspaceId } } })

export function useGbpOverview(workspaceId: string) {
  return useQuery({
    queryKey: gbpKeys.overview(workspaceId),
    queryFn: async () =>
      unwrap(await api.GET('/workspaces/{workspaceId}/local-presence', ws(workspaceId))).data,
  })
}

export function useGbpLocation(workspaceId: string, id: string | null) {
  return useQuery({
    queryKey: gbpKeys.location(workspaceId, id ?? ''),
    enabled: id !== null,
    queryFn: async () =>
      unwrap(
        await api.GET('/workspaces/{workspaceId}/local-presence/locations/{locationId}', {
          params: { path: { workspaceId, locationId: id ?? '' } },
        }),
      ).data,
  })
}

export function useGbpReviews(workspaceId: string, f: ReviewFilters) {
  return useQuery({
    queryKey: gbpKeys.reviews(workspaceId, f),
    queryFn: async () =>
      unwrap(
        await api.GET('/workspaces/{workspaceId}/local-presence/reviews', {
          params: {
            path: { workspaceId },
            query: {
              location: f.location || undefined,
              rating: f.rating ? Number(f.rating) : undefined,
              unanswered: f.unanswered || undefined,
              q: f.q || undefined,
            },
          },
        }),
      ).data,
  })
}

export function useGbpReview(workspaceId: string, id: string | null) {
  return useQuery({
    queryKey: gbpKeys.review(workspaceId, id ?? ''),
    enabled: id !== null,
    queryFn: async () =>
      unwrap(
        await api.GET('/workspaces/{workspaceId}/local-presence/reviews/{reviewId}', {
          params: { path: { workspaceId, reviewId: id ?? '' } },
        }),
      ).data,
  })
}

export function useGbpAction(workspaceId: string) {
  const queryClient = useQueryClient()
  return useMutation<unknown, Error, () => Promise<unknown>>({
    mutationFn: async (run) => run(),
    onSettled: () => queryClient.invalidateQueries({ queryKey: gbpKeys.all(workspaceId) }),
  })
}

export const moderationTone = {
  PENDING: 'pending',
  APPROVED: 'success',
  REJECTED: 'danger',
} as const

export function stars(rating: number): string {
  return '★'.repeat(rating) + '☆'.repeat(5 - rating)
}
