import { TriangleAlert } from 'lucide-react'
import { useTranslation } from 'react-i18next'
import { Button } from '../ui/Button.tsx'
import { EmptyState } from './EmptyState.tsx'

interface ErrorStateProps {
  title?: string
  body?: string
  /** request_id from the API error envelope, shown so support can find the logs. */
  requestId?: string
  onRetry?: () => void
}

export function ErrorState({ title, body, requestId, onRetry }: ErrorStateProps) {
  const { t } = useTranslation()
  return (
    <div role="alert">
      <EmptyState
        icon={TriangleAlert}
        title={title ?? t('states.errorTitle')}
        body={body ?? t('states.errorBody')}
        action={
          <div className="flex flex-col items-center gap-3">
            {requestId && (
              <p className="font-mono text-xs text-fg-muted">
                {t('states.reference', { id: requestId })}
              </p>
            )}
            {onRetry && <Button onClick={onRetry}>{t('states.retry')}</Button>}
          </div>
        }
      />
    </div>
  )
}
