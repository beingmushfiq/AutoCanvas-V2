import { useQuery } from '@tanstack/react-query'
import type { components } from '@autocanvas/api-client'
import { api, unwrap } from '../../lib/api.ts'

export type DemoTaskKey = 'draft_ai' | 'schedule' | 'approve' | 'reply'
type Workspace = components['schemas']['Workspace']

/** The order a visitor naturally does things in, and where each task is done. */
export const DEMO_TASKS: { key: DemoTaskKey; to: string }[] = [
  { key: 'draft_ai', to: '/ai-studio' },
  { key: 'approve', to: '/library?tab=posts' },
  { key: 'schedule', to: '/calendar' },
  { key: 'reply', to: '/inbox' },
]

export const isDemoWorkspace = (workspace: Workspace) => workspace.demo != null

/** What the visitor has done in their sandbox; refreshed while they work. */
export function useDemoProgress(workspaceId: string, enabled: boolean) {
  return useQuery({
    queryKey: ['workspaces', workspaceId, 'demo', 'progress'],
    enabled,
    queryFn: async () =>
      unwrap(
        await api.GET('/workspaces/{workspaceId}/demo/progress', {
          params: { path: { workspaceId } },
        }),
      ).data,
    refetchInterval: 8_000,
    refetchOnWindowFocus: true,
  })
}

/** Whole hours left before the sandbox is deleted (at least 1 while it exists). */
export function hoursLeft(expiresAt: string): number {
  return Math.max(1, Math.ceil((new Date(expiresAt).getTime() - Date.now()) / 3_600_000))
}
