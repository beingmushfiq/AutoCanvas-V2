import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import type { components } from '@autocanvas/api-client'
import { api, unwrap } from '../../lib/api.ts'

export type GrowthMap = components['schemas']['GrowthMap']
export type GrowthObject = components['schemas']['GrowthObject']
export type GrowthPlan = components['schemas']['GrowthPlanData']
export type GrowthMetrics = components['schemas']['GrowthMetrics']
export type GrowthUsage = components['schemas']['GrowthUsage']
export type PlanService = components['schemas']['GrowthItemInput']['service']

export const PLAN_SERVICES: PlanService[] = [
  'content',
  'ugc_campaign',
  'whatsapp_campaign',
  'website',
  'gbp_location',
]

export const growthKeys = {
  all: (ws: string) => ['workspaces', ws, 'growth'] as const,
  part: (ws: string, part: string, ...args: (string | number | null)[]) =>
    ['workspaces', ws, 'growth', part, ...args] as const,
}

const p = (workspaceId: string) => ({ params: { path: { workspaceId } } })

export function useGrowthMap(ws: string, brand: string | null) {
  return useQuery({
    queryKey: growthKeys.part(ws, 'map', brand),
    queryFn: async () =>
      unwrap(
        await api.GET('/workspaces/{workspaceId}/growth/map', {
          params: { path: { workspaceId: ws }, query: { brand: brand ?? undefined } },
        }),
      ).data,
  })
}

export function useGrowthPlans(ws: string) {
  return useQuery({
    queryKey: growthKeys.part(ws, 'plans'),
    queryFn: async () =>
      unwrap(await api.GET('/workspaces/{workspaceId}/growth/plans', p(ws))).data,
  })
}

export function useGrowthPlan(ws: string, id: string | null) {
  return useQuery({
    queryKey: growthKeys.part(ws, 'plan', id),
    enabled: id !== null,
    queryFn: async () =>
      unwrap(
        await api.GET('/workspaces/{workspaceId}/growth/plans/{planId}', {
          params: { path: { workspaceId: ws, planId: id ?? '' } },
        }),
      ).data,
  })
}

export function useGrowthCandidates(
  ws: string,
  service: PlanService,
  brand: string | null,
  enabled: boolean,
) {
  return useQuery({
    queryKey: growthKeys.part(ws, 'candidates', service, brand),
    enabled,
    queryFn: async () =>
      unwrap(
        await api.GET('/workspaces/{workspaceId}/growth/candidates', {
          params: { path: { workspaceId: ws }, query: { service, brand: brand ?? undefined } },
        }),
      ).data,
  })
}

export function useGrowthAssets(ws: string, brand: string | null) {
  return useQuery({
    queryKey: growthKeys.part(ws, 'assets', brand),
    queryFn: async () =>
      unwrap(
        await api.GET('/workspaces/{workspaceId}/growth/assets', {
          params: { path: { workspaceId: ws }, query: { brand: brand ?? undefined } },
        }),
      ).data,
  })
}

export function useGrowthActivity(ws: string, service: string, brand: string | null) {
  return useQuery({
    queryKey: growthKeys.part(ws, 'activity', service, brand),
    queryFn: async () =>
      unwrap(
        await api.GET('/workspaces/{workspaceId}/growth/activity', {
          params: {
            path: { workspaceId: ws },
            query: { service: service || undefined, brand: brand ?? undefined },
          },
        }),
      ).data,
  })
}

export function useGrowthCosts(ws: string, days: 7 | 30 | 90, enabled: boolean) {
  return useQuery({
    queryKey: growthKeys.part(ws, 'costs', days),
    enabled,
    queryFn: async () =>
      unwrap(
        await api.GET('/workspaces/{workspaceId}/growth/costs', {
          params: { path: { workspaceId: ws }, query: { days } },
        }),
      ).data,
  })
}

export function useGrowthMetrics(ws: string, days: number, brand: string | null) {
  return useQuery({
    queryKey: growthKeys.part(ws, 'metrics', days, brand),
    queryFn: async () =>
      unwrap(
        await api.GET('/workspaces/{workspaceId}/growth/metrics', {
          params: {
            path: { workspaceId: ws },
            query: { days: days as 30, brand: brand ?? undefined },
          },
        }),
      ).data,
  })
}

export function useGrowthUsage(ws: string) {
  return useQuery({
    queryKey: growthKeys.part(ws, 'usage'),
    queryFn: async () =>
      unwrap(await api.GET('/workspaces/{workspaceId}/growth/usage', p(ws))).data,
  })
}

export function useGrowthAction(ws: string) {
  const queryClient = useQueryClient()
  return useMutation<unknown, Error, () => Promise<unknown>>({
    mutationFn: async (run) => run(),
    onSettled: () => queryClient.invalidateQueries({ queryKey: growthKeys.all(ws) }),
  })
}
