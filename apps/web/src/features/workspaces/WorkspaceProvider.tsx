import { useQuery } from '@tanstack/react-query'
import { useCallback, useMemo, useState, type ReactNode } from 'react'
import { LoadingState } from '../../components/states/LoadingState.tsx'
import { ErrorState } from '../../components/states/ErrorState.tsx'
import { api, ApiError, unwrap } from '../../lib/api.ts'
import { readStored, writeStored } from '../../lib/storage.ts'
import { ACTIVE_WORKSPACE_KEY, WorkspaceContext, workspacesQueryKey } from './workspaceStore.ts'

/**
 * Loads the caller's workspaces and tracks the active one. The choice is remembered locally;
 * the server still checks membership on every request (it never trusts this value).
 */
export function WorkspaceProvider({ children }: { children: ReactNode }) {
  const query = useQuery({
    queryKey: workspacesQueryKey,
    queryFn: async () => unwrap(await api.GET('/workspaces')).data,
  })
  const [activeId, setActiveId] = useState(() => readStored(ACTIVE_WORKSPACE_KEY))

  const setActive = useCallback((id: string) => {
    writeStored(ACTIVE_WORKSPACE_KEY, id)
    setActiveId(id)
  }, [])

  const value = useMemo(() => {
    const workspaces = query.data ?? []
    const active = workspaces.find((w) => w.id === activeId) ?? workspaces[0]
    if (!active) return null
    return {
      workspaces,
      active,
      setActive,
      can: (permission: string) => active.membership.permissions.includes(permission),
    }
  }, [query.data, activeId, setActive])

  if (query.isPending) {
    return (
      <div className="mx-auto w-full max-w-md p-10">
        <LoadingState />
      </div>
    )
  }
  if (query.isError || !value) {
    const error = query.error instanceof ApiError ? query.error : undefined
    return <ErrorState requestId={error?.requestId} onRetry={() => void query.refetch()} />
  }

  return <WorkspaceContext.Provider value={value}>{children}</WorkspaceContext.Provider>
}
