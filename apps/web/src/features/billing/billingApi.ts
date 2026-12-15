import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import type { components } from '@autocanvas/api-client'
import { api, unwrap } from '../../lib/api.ts'
import { workspacesQueryKey } from '../workspaces/workspaceStore.ts'

export type BillingOverview =
  components['responses']['BillingOverview']['content']['application/json']['data']
export type Plan = components['schemas']['Plan']
export type Invoice = components['schemas']['Invoice']

export const billingKeys = {
  all: (ws: string) => ['workspaces', ws, 'billing'] as const,
  overview: (ws: string) => ['workspaces', ws, 'billing', 'overview'] as const,
  plans: (ws: string) => ['workspaces', ws, 'billing', 'plans'] as const,
  invoices: (ws: string) => ['workspaces', ws, 'billing', 'invoices'] as const,
}

export function useBillingOverview(ws: string, refetchInterval: number | false = false) {
  return useQuery({
    queryKey: billingKeys.overview(ws),
    queryFn: async () =>
      unwrap(
        await api.GET('/workspaces/{workspaceId}/billing', {
          params: { path: { workspaceId: ws } },
        }),
      ).data,
    refetchInterval,
  })
}

export function usePlans(ws: string) {
  return useQuery({
    queryKey: billingKeys.plans(ws),
    queryFn: async () =>
      unwrap(
        await api.GET('/workspaces/{workspaceId}/billing/plans', {
          params: { path: { workspaceId: ws } },
        }),
      ).data,
    staleTime: 5 * 60_000,
  })
}

export function useInvoices(ws: string, enabled: boolean) {
  return useQuery({
    queryKey: billingKeys.invoices(ws),
    enabled,
    queryFn: async () =>
      unwrap(
        await api.GET('/workspaces/{workspaceId}/billing/invoices', {
          params: { path: { workspaceId: ws } },
        }),
      ).data,
  })
}

/** Runs a billing mutation, then refreshes billing data and the workspace (plan, branding). */
export function useBillingAction(ws: string) {
  const queryClient = useQueryClient()
  return useMutation<unknown, Error, () => Promise<unknown>>({
    mutationFn: async (run) => run(),
    onSettled: async () => {
      await queryClient.invalidateQueries({ queryKey: billingKeys.all(ws) })
      await queryClient.invalidateQueries({ queryKey: workspacesQueryKey, exact: true })
    },
  })
}

/** Sends the person to a checkout or portal page: in-app for the simulated gateway, otherwise the provider. */
export function goTo(url: string, navigate: (to: string) => void) {
  if (url.startsWith(window.location.origin)) navigate(url.slice(window.location.origin.length))
  else window.location.assign(url)
}

export function money(minor: number, currency: string, locale: string) {
  return new Intl.NumberFormat(locale, {
    style: 'currency',
    currency,
    minimumFractionDigits: minor % 100 === 0 ? 0 : 2,
  }).format(minor / 100)
}
