import { useCurrentUser } from '../../features/auth/session.ts'
import { LandingPage } from '../../features/public/LandingPage.tsx'
import { WorkspaceProvider } from '../../features/workspaces/WorkspaceProvider.tsx'
import { LandingRedirect } from './LandingRedirect.tsx'

/**
 * Root `/` gate:
 * - Signed-in users redirect directly to `/social-hub` (or `/ugc-studio` for invited creators) per D-011.
 * - Signed-out visitors and search/AI crawlers receive the public Editorial Studio landing page.
 */
export function RootRoute() {
  const { data: user } = useCurrentUser()
  if (user) {
    return (
      <WorkspaceProvider>
        <LandingRedirect />
      </WorkspaceProvider>
    )
  }
  return <LandingPage />
}
