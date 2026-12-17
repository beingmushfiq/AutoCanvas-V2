import { useEffect } from 'react'
import { isRouteErrorResponse, useRouteError } from 'react-router'
import { reportError } from '../../lib/errorReporting.ts'
import { ErrorState } from '../../components/states/ErrorState.tsx'
import { NotFoundPage } from './NotFoundPage.tsx'

/** Router-level error boundary: a crash in one screen shows a recoverable error, not a blank page. */
export function RouteErrorPage() {
  const error = useRouteError()
  const notFound = isRouteErrorResponse(error) && error.status === 404
  useEffect(() => {
    if (!notFound) reportError(error)
  }, [error, notFound])
  if (notFound) return <NotFoundPage />
  return (
    <div className="px-4 py-16">
      <ErrorState onRetry={() => window.location.reload()} />
    </div>
  )
}
