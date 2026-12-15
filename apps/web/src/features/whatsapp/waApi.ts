import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import type { components } from '@autocanvas/api-client'
import { api, unwrap } from '../../lib/api.ts'

export type WaNumber = components['schemas']['WaNumberData']
export type WaContact = components['schemas']['WaContactData']
export type WaConversation = components['schemas']['WaConversationData']
export type WaMessage = components['schemas']['WaMessageData']
export type WaTemplate = components['schemas']['WaTemplateData']
export type WaFlow = components['schemas']['WaFlowData']
export type WaFlowStep = components['schemas']['WaFlowStep']
export type WaCampaign = components['schemas']['WaCampaignData']

export const waKeys = {
  all: (ws: string) => ['workspaces', ws, 'whatsapp'] as const,
  overview: (ws: string) => ['workspaces', ws, 'whatsapp', 'overview'] as const,
  conversations: (ws: string, filter: string) =>
    ['workspaces', ws, 'whatsapp', 'conversations', filter] as const,
  conversation: (ws: string, id: string) =>
    ['workspaces', ws, 'whatsapp', 'conversation', id] as const,
  contacts: (ws: string, q: string) => ['workspaces', ws, 'whatsapp', 'contacts', q] as const,
  contact: (ws: string, id: string) => ['workspaces', ws, 'whatsapp', 'contact', id] as const,
  templates: (ws: string) => ['workspaces', ws, 'whatsapp', 'templates'] as const,
  flows: (ws: string) => ['workspaces', ws, 'whatsapp', 'flows'] as const,
  campaigns: (ws: string) => ['workspaces', ws, 'whatsapp', 'campaigns'] as const,
}

const p = (workspaceId: string) => ({ params: { path: { workspaceId } } })

export function useWaOverview(ws: string) {
  return useQuery({
    queryKey: waKeys.overview(ws),
    queryFn: async () => unwrap(await api.GET('/workspaces/{workspaceId}/whatsapp', p(ws))).data,
  })
}

export function useWaConversations(ws: string, filter: string) {
  return useQuery({
    queryKey: waKeys.conversations(ws, filter),
    queryFn: async () =>
      unwrap(
        await api.GET('/workspaces/{workspaceId}/whatsapp/conversations', {
          params: { path: { workspaceId: ws }, query: { filter: filter as 'open' } },
        }),
      ).data,
    refetchInterval: 10_000,
  })
}

export function useWaConversation(ws: string, id: string | null) {
  return useQuery({
    queryKey: waKeys.conversation(ws, id ?? ''),
    enabled: id !== null,
    queryFn: async () =>
      unwrap(
        await api.GET('/workspaces/{workspaceId}/whatsapp/conversations/{conversationId}', {
          params: { path: { workspaceId: ws, conversationId: id ?? '' } },
        }),
      ).data,
    // While messages are still on their way, keep their status fresh.
    refetchInterval: (q) =>
      q.state.data?.messages?.some((m) => m.status === 'queued' || m.status === 'accepted')
        ? 2000
        : 10_000,
  })
}

export function useWaContacts(ws: string, q: string) {
  return useQuery({
    queryKey: waKeys.contacts(ws, q),
    queryFn: async () =>
      unwrap(
        await api.GET('/workspaces/{workspaceId}/whatsapp/contacts', {
          params: { path: { workspaceId: ws }, query: { q: q || undefined } },
        }),
      ).data,
  })
}

export function useWaContact(ws: string, id: string | null) {
  return useQuery({
    queryKey: waKeys.contact(ws, id ?? ''),
    enabled: id !== null,
    queryFn: async () =>
      unwrap(
        await api.GET('/workspaces/{workspaceId}/whatsapp/contacts/{contactId}', {
          params: { path: { workspaceId: ws, contactId: id ?? '' } },
        }),
      ).data,
  })
}

export function useWaTemplates(ws: string) {
  return useQuery({
    queryKey: waKeys.templates(ws),
    queryFn: async () =>
      unwrap(await api.GET('/workspaces/{workspaceId}/whatsapp/templates', p(ws))).data,
  })
}

export function useWaFlows(ws: string) {
  return useQuery({
    queryKey: waKeys.flows(ws),
    queryFn: async () =>
      unwrap(await api.GET('/workspaces/{workspaceId}/whatsapp/flows', p(ws))).data,
  })
}

export function useWaCampaigns(ws: string) {
  return useQuery({
    queryKey: waKeys.campaigns(ws),
    queryFn: async () =>
      unwrap(await api.GET('/workspaces/{workspaceId}/whatsapp/campaigns', p(ws))).data,
  })
}

/** Runs a WhatsApp mutation, then refreshes all WhatsApp data. */
export function useWaAction(ws: string) {
  const queryClient = useQueryClient()
  return useMutation<unknown, Error, () => Promise<unknown>>({
    mutationFn: async (run) => run(),
    onSettled: () => queryClient.invalidateQueries({ queryKey: waKeys.all(ws) }),
  })
}

export const messageTone = {
  queued: 'pending',
  accepted: 'pending',
  sent: 'info',
  delivered: 'success',
  read: 'success',
  failed: 'danger',
  blocked: 'danger',
  received: 'info',
} as const
export const templateTone = {
  draft: 'info',
  pending: 'pending',
  approved: 'success',
  rejected: 'danger',
  paused: 'warning',
  disabled: 'danger',
} as const

/** Renders {{1}}, {{2}}… with the given values. */
export function renderTemplate(body: string, values: string[]): string {
  return body.replace(/\{\{(\d+)\}\}/g, (match, n: string) => values[Number(n) - 1] || match)
}
