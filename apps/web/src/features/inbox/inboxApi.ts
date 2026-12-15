import { useQuery } from '@tanstack/react-query'
import type { components } from '@autocanvas/api-client'
import { api, unwrap } from '../../lib/api.ts'

export type Conversation = components['schemas']['InboxConversationDetail']
export type ConversationSummary = components['schemas']['InboxConversationSummary']

export const inboxKeys = {
  all: (ws: string) => ['workspaces', ws, 'inbox'] as const,
  list: (ws: string, status: string, assigned: string) =>
    ['workspaces', ws, 'inbox', 'list', status, assigned] as const,
  detail: (ws: string, id: string) => ['workspaces', ws, 'inbox', 'detail', id] as const,
  sources: (ws: string) => ['workspaces', ws, 'inbox', 'sources'] as const,
  people: (ws: string) => ['workspaces', ws, 'people'] as const,
}

export function usePeople(workspaceId: string) {
  return useQuery({
    queryKey: inboxKeys.people(workspaceId),
    queryFn: async () =>
      unwrap(
        await api.GET('/workspaces/{workspaceId}/people', { params: { path: { workspaceId } } }),
      ).data,
    staleTime: 60_000,
  })
}
