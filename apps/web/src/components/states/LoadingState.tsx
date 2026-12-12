import { useTranslation } from 'react-i18next'
import { Skeleton } from '../ui/Skeleton.tsx'

/** Skeleton rows with a polite live label so assistive tech knows content is loading. */
export function LoadingState({ rows = 3, label }: { rows?: number; label?: string }) {
  const { t } = useTranslation()
  return (
    <div role="status" aria-live="polite" className="flex flex-col gap-3">
      <span className="sr-only">{label ?? t('states.loading')}</span>
      {Array.from({ length: rows }, (_, index) => (
        <Skeleton key={index} className="h-5 w-full last:w-2/3" />
      ))}
    </div>
  )
}
