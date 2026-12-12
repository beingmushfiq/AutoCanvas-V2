import { createContext, useContext } from 'react'
import type { components } from '@autocanvas/api-client'

export type Workspace = components['schemas']['Workspace']

export interface WorkspaceContextValue {
  workspaces: Workspace[]
  active: Workspace
  setActive: (id: string) => void
  /** True when the caller's membership grants the permission key in the active workspace. */
  can: (permission: string) => boolean
}

export const WorkspaceContext = createContext<WorkspaceContextValue | null>(null)

export const ACTIVE_WORKSPACE_KEY = 'autocanvas.workspace'
export const workspacesQueryKey = ['workspaces'] as const

export function useWorkspace(): WorkspaceContextValue {
  const value = useContext(WorkspaceContext)
  if (!value) throw new Error('useWorkspace must be used inside <WorkspaceProvider>')
  return value
}
