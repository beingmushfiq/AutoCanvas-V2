import type { ReactNode } from 'react'
import { Navigate, useLocation } from 'react-router'
import { ErrorState } from '../../components/states/ErrorState.tsx'
import { LoadingState } from '../../components/states/LoadingState.tsx'
import { ApiError } from '../../lib/api.ts'
import { ActiveBrandProvider } from '../brands/ActiveBrandProvider.tsx'
import { WorkspaceProvider } from '../workspaces/WorkspaceProvider.tsx'
import { useCurrentUser } from './session.ts'

/** Route guard: signed-out visitors go to sign-in and come back afterwards. */
export function RequireAuth({ children }: { children: ReactNode }) {
  const location = useLocation()
  const { data: user, isPending, isError, error, refetch } = useCurrentUser()

  if (isPending) {
    return (
      <div className="mx-auto w-full max-w-md p-10">
        <LoadingState />
      </div>
    )
  }
  if (isError) {
    return (
      <ErrorState
        requestId={error instanceof ApiError ? error.requestId : undefined}
        onRetry={() => void refetch()}
      />
    )
  }
  if (!user) {
    const next = `${location.pathname}${location.search}`
    return <Navigate to={`/sign-in?next=${encodeURIComponent(next)}`} replace />
  }

  return (
    <WorkspaceProvider>
      <ActiveBrandProvider>{children}</ActiveBrandProvider>
    </WorkspaceProvider>
  )
}
