import { useQuery } from '@tanstack/react-query'
import type { components } from '@autocanvas/api-client'
import { api, unwrap } from '../../lib/api.ts'

export type Member = components['schemas']['Member']
export type Invitation = components['schemas']['Invitation']
export type Role = components['schemas']['Role']

export const teamKeys = {
  members: (workspaceId: string) => ['workspaces', workspaceId, 'members'] as const,
  invitations: (workspaceId: string) => ['workspaces', workspaceId, 'invitations'] as const,
  roles: (workspaceId: string) => ['workspaces', workspaceId, 'roles'] as const,
}

const path = (workspaceId: string) => ({ params: { path: { workspaceId } } })

export function useMembers(workspaceId: string) {
  return useQuery({
    queryKey: teamKeys.members(workspaceId),
    queryFn: async () =>
      unwrap(await api.GET('/workspaces/{workspaceId}/members', path(workspaceId))).data,
  })
}

export function useInvitations(workspaceId: string, enabled: boolean) {
  return useQuery({
    queryKey: teamKeys.invitations(workspaceId),
    enabled,
    queryFn: async () =>
      unwrap(await api.GET('/workspaces/{workspaceId}/invitations', path(workspaceId))).data,
  })
}

export function useRoles(workspaceId: string) {
  return useQuery({
    queryKey: teamKeys.roles(workspaceId),
    staleTime: 5 * 60_000,
    queryFn: async () =>
      unwrap(await api.GET('/workspaces/{workspaceId}/roles', path(workspaceId))).data,
  })
}
