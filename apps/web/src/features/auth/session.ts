import { useQuery, useQueryClient } from '@tanstack/react-query'
import type { components } from '@autocanvas/api-client'
import { api, ApiError, unwrap } from '../../lib/api.ts'

export type CurrentUser = components['schemas']['CurrentUserResponse']['data']

export const meQueryKey = ['me'] as const

/** The signed-in user, or null when signed out (401). Other failures are real errors. */
export async function fetchCurrentUser(): Promise<CurrentUser | null> {
  const result = await api.GET('/me')
  if (result.response.status === 401) return null
  return unwrap(result).data
}

export function useCurrentUser() {
  return useQuery({
    queryKey: meQueryKey,
    queryFn: fetchCurrentUser,
    staleTime: 60_000,
    retry: false,
  })
}

/** Signed-in user for components rendered inside RequireAuth. */
export function useSignedInUser(): CurrentUser {
  const { data } = useCurrentUser()
  if (!data) throw new Error('useSignedInUser must be used inside <RequireAuth>')
  return data
}

export function useSignOut() {
  const queryClient = useQueryClient()
  return async () => {
    try {
      unwrap(await api.POST('/auth/logout'))
    } catch (error) {
      // Already signed out (e.g. session expired) is fine; anything else is surfaced.
      if (!(error instanceof ApiError) || error.status !== 401) throw error
    }
    queryClient.clear()
    queryClient.setQueryData(meQueryKey, null)
  }
}
