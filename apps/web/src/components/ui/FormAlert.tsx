import { TriangleAlert } from 'lucide-react'
import { useTranslation } from 'react-i18next'
import { Link } from 'react-router'
import { ApiError } from '../../lib/api.ts'

/**
 * Form-level failure message. Validation errors are shown on fields; this covers everything
 * else and includes the request reference so support can find the logs.
 */
export function FormAlert({ error, message }: { error?: unknown; message?: string }) {
  const { t } = useTranslation()
  if (!error && !message) return null
  const apiError = error instanceof ApiError ? error : undefined
  const text = message ?? apiError?.message ?? t('states.errorTitle')

  return (
    <div
      role="alert"
      className="flex items-start gap-2 rounded-control border border-danger/40 bg-danger/8 p-3 text-sm text-fg"
    >
      <TriangleAlert aria-hidden className="mt-0.5 size-4 shrink-0 text-danger" />
      <div className="flex flex-col gap-0.5">
        <span>{text}</span>
        {apiError?.code === 'plan.limit_reached' && (
          <Link
            to="/billing?tab=plans"
            className="font-medium text-accent underline-offset-2 hover:underline"
          >
            {t('billing.seePlans')}
          </Link>
        )}
        {apiError?.requestId && apiError.status >= 500 && (
          <span className="font-mono text-xs text-fg-muted">
            {t('states.reference', { id: apiError.requestId })}
          </span>
        )}
      </div>
    </div>
  )
}
