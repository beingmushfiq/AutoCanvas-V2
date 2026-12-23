import { useTranslation } from 'react-i18next'
import { Skeleton } from '../components/ui/Skeleton.tsx'

/**
 * While a route's code loads: the page frame with a header and rows in place, so the screen keeps
 * its shape instead of flashing a centred logo.
 */
export function RouteFallback() {
  const { t } = useTranslation()
  return (
    <div role="status" aria-live="polite" className="page-frame">
      <span className="sr-only">{t('states.loading')}</span>
      <Skeleton className="h-7 w-48" />
      <Skeleton className="mt-2 h-4 w-80 max-w-full" />
      <div className="mt-8 flex flex-col gap-3">
        {[0, 1, 2, 3, 4].map((row) => (
          <Skeleton key={row} className="h-11 w-full" />
        ))}
      </div>
    </div>
  )
}
