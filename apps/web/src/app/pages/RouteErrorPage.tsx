import { isRouteErrorResponse, useRouteError } from 'react-router'
import { ErrorState } from '../../components/states/ErrorState.tsx'
import { NotFoundPage } from './NotFoundPage.tsx'

/** Router-level error boundary: a crash in one screen shows a recoverable error, not a blank page. */
export function RouteErrorPage() {
  const error = useRouteError()
  if (isRouteErrorResponse(error) && error.status === 404) return <NotFoundPage />
  return (
    <div className="px-4 py-16">
      <ErrorState onRetry={() => window.location.reload()} />
    </div>
  )
}
