import { Navigate } from 'react-router'
import { useWorkspace } from '../../features/workspaces/workspaceStore.ts'
import { landingPath } from '../moduleVisibility.ts'
import { DEFAULT_LANDING_PATH } from '../navigation.ts'

/** Opens the feed, or UGC Studio for invited creators. */
export function LandingRedirect() {
  const { can } = useWorkspace()
  return <Navigate to={landingPath(can, DEFAULT_LANDING_PATH)} replace />
}
