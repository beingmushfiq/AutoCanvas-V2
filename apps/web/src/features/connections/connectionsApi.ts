import { useQuery } from '@tanstack/react-query'
import type { components } from '@autocanvas/api-client'
import { api, unwrap } from '../../lib/api.ts'

export type Provider = components['schemas']['ProviderCatalogItem']
export type Connection = components['schemas']['Connection']
export type SocialAccount = components['schemas']['SocialAccount']
export type Capability = components['schemas']['Capability']

export const connectionKeys = {
  providers: (workspaceId: string) => ['workspaces', workspaceId, 'providers'] as const,
  list: (workspaceId: string) => ['workspaces', workspaceId, 'connections'] as const,
}

export function useProviders(workspaceId: string) {
  return useQuery({
    queryKey: connectionKeys.providers(workspaceId),
    staleTime: 5 * 60_000,
    queryFn: async () =>
      unwrap(
        await api.GET('/workspaces/{workspaceId}/integrations/providers', {
          params: { path: { workspaceId } },
        }),
      ).data,
  })
}

export function useConnections(workspaceId: string) {
  return useQuery({
    queryKey: connectionKeys.list(workspaceId),
    queryFn: async () =>
      unwrap(
        await api.GET('/workspaces/{workspaceId}/connections', {
          params: { path: { workspaceId } },
        }),
      ).data,
  })
}
