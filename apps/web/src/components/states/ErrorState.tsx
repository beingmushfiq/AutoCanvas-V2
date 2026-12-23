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
  compact?: boolean
}

export function ErrorState({ title, body, requestId, onRetry, compact }: ErrorStateProps) {
  const { t } = useTranslation()
  return (
    <div role="alert">
      <EmptyState
        icon={TriangleAlert}
        tone="danger"
        compact={compact}
        title={title ?? t('states.errorTitle')}
        body={body ?? t('states.errorBody')}
        action={
          onRetry || requestId ? (
            <div className="flex flex-col items-center gap-2">
              {onRetry && (
                <Button variant="secondary" size="sm" onClick={onRetry}>
                  {t('states.retry')}
                </Button>
              )}
              {requestId && (
                <p className="font-mono text-[11px] text-fg-subtle">
                  {t('states.reference', { id: requestId })}
                </p>
              )}
            </div>
          ) : undefined
        }
      />
    </div>
  )
}
