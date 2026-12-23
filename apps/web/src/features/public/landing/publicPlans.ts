import { useQuery } from '@tanstack/react-query'
import type { components } from '@autocanvas/api-client'
import { api, unwrap } from '../../../lib/api.ts'

export type PublicPlan = components['schemas']['PublicPlan']

/** The public plan catalogue (no sign-in): the same plans and prices the billing page sells. */
export function usePublicPlans() {
  return useQuery({
    queryKey: ['public', 'plans'],
    queryFn: async () => unwrap(await api.GET('/public/plans')).data,
    staleTime: 10 * 60_000,
    retry: 1,
  })
}
