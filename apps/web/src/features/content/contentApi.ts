import { useQuery } from '@tanstack/react-query'
import type { components } from '@autocanvas/api-client'
import { api, unwrap } from '../../lib/api.ts'

export type ContentItem = components['schemas']['ContentItem']
export type ContentSummary = components['schemas']['ContentSummary']
export type ContentStatus = components['schemas']['ContentStatus']
export type Destination = components['schemas']['PublishingDestination']
export type ValidationIssue = components['schemas']['ValidationIssue']
export type SocialAccount = components['schemas']['SocialAccount']

export const contentKeys = {
  all: (workspaceId: string) => ['workspaces', workspaceId, 'content'] as const,
  list: (workspaceId: string, brandId: string | null) =>
    ['workspaces', workspaceId, 'content', 'list', brandId ?? 'all'] as const,
  detail: (workspaceId: string, id: string) =>
    ['workspaces', workspaceId, 'content', 'item', id] as const,
  accounts: (workspaceId: string, brandId: string) =>
    ['workspaces', workspaceId, 'accounts', brandId] as const,
  overview: (workspaceId: string) => ['workspaces', workspaceId, 'overview'] as const,
  calendar: (workspaceId: string, from: string, to: string, brandId: string | null) =>
    ['workspaces', workspaceId, 'calendar', from, to, brandId ?? 'all'] as const,
}

export function useContentList(workspaceId: string, brandId: string | null) {
  return useQuery({
    queryKey: contentKeys.list(workspaceId, brandId),
    queryFn: async () =>
      unwrap(
        await api.GET('/workspaces/{workspaceId}/content', {
          params: { path: { workspaceId }, query: { brand_id: brandId ?? undefined } },
        }),
      ),
  })
}

/** Polls while anything is publishing, so outcomes appear without a reload. */
export function useContent(workspaceId: string, contentId: string) {
  return useQuery({
    queryKey: contentKeys.detail(workspaceId, contentId),
    queryFn: async () =>
      unwrap(
        await api.GET('/workspaces/{workspaceId}/content/{contentId}', {
          params: { path: { workspaceId, contentId } },
        }),
      ).data,
    refetchInterval: (q) =>
      q.state.data?.destinations.some((d) =>
        ['scheduled', 'publishing', 'provider_processing', 'unknown_outcome'].includes(d.status),
      )
        ? 5000
        : false,
  })
}

export function useBrandAccounts(workspaceId: string, brandId: string | null) {
  return useQuery({
    queryKey: contentKeys.accounts(workspaceId, brandId ?? ''),
    enabled: brandId !== null,
    queryFn: async () =>
      unwrap(
        await api.GET('/workspaces/{workspaceId}/social-accounts', {
          params: { path: { workspaceId }, query: { brand_id: brandId ?? undefined } },
        }),
      ).data,
  })
}

export const IN_FLIGHT: Destination['status'][] = [
  'publishing',
  'provider_processing',
  'unknown_outcome',
]
