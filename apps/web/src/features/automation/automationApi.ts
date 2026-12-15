import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import type { components } from '@autocanvas/api-client'
import { api, unwrap } from '../../lib/api.ts'

export type Workflow = components['schemas']['Workflow']
export type Definition = components['schemas']['WorkflowDefinition']
export type RunDetail = components['schemas']['WorkflowRunDetail']
export type RunSummary = components['schemas']['WorkflowRunSummary']
export type Step = components['schemas']['WorkflowStep']
export type Catalog = components['schemas']['AutomationCatalogResponse']['data']

export const automationKeys = {
  all: (ws: string) => ['workspaces', ws, 'automation'] as const,
  overview: (ws: string) => ['workspaces', ws, 'automation', 'overview'] as const,
  catalog: (ws: string) => ['workspaces', ws, 'automation', 'catalog'] as const,
  runs: (ws: string) => ['workspaces', ws, 'automation', 'runs'] as const,
  approvals: (ws: string) => ['workspaces', ws, 'automation', 'approvals'] as const,
}

export function useAutomationOverview(ws: string) {
  return useQuery({
    queryKey: automationKeys.overview(ws),
    queryFn: async () =>
      unwrap(
        await api.GET('/workspaces/{workspaceId}/automation', {
          params: { path: { workspaceId: ws } },
        }),
      ).data,
  })
}

export function useCatalog(ws: string) {
  return useQuery({
    queryKey: automationKeys.catalog(ws),
    queryFn: async () =>
      unwrap(
        await api.GET('/workspaces/{workspaceId}/automation/catalog', {
          params: { path: { workspaceId: ws } },
        }),
      ).data,
    staleTime: 5 * 60_000,
  })
}

/** Runs a mutation, then refreshes everything automation-related. */
export function useAutomationAction(ws: string) {
  const queryClient = useQueryClient()
  return useMutation<unknown, Error, () => Promise<unknown>>({
    mutationFn: async (run) => run(),
    onSettled: () => queryClient.invalidateQueries({ queryKey: automationKeys.all(ws) }),
  })
}

/** Every connected account in the workspace (scope and per-account pause). */
export function useWorkspaceAccounts(ws: string) {
  return useQuery({
    queryKey: ['workspaces', ws, 'automation', 'accounts'],
    queryFn: async () =>
      unwrap(
        await api.GET('/workspaces/{workspaceId}/social-accounts', {
          params: { path: { workspaceId: ws } },
        }),
      ).data,
  })
}
