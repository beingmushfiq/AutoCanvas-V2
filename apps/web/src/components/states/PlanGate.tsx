import { Lock } from 'lucide-react'
import { useTranslation } from 'react-i18next'
import { Link } from 'react-router'
import { Button } from '../ui/Button.tsx'
import { EmptyState } from './EmptyState.tsx'

/**
 * "Not on your plan" (DESIGN_CONTRACT §6): says what the feature unlocks and how to get it, instead
 * of a zero limit shown as "limit reached".
 */
export function PlanGate({
  feature,
  body,
  canUpgrade = true,
  compact,
}: {
  /** The feature's name, e.g. "Advertising". */
  feature: string
  /** What the feature does for the customer, in one sentence. */
  body?: string
  /** False for people without billing.manage: they're told who can upgrade instead. */
  canUpgrade?: boolean
  compact?: boolean
}) {
  const { t } = useTranslation()
  return (
    <EmptyState
      icon={Lock}
      compact={compact}
      title={t('states.planGateTitle', { feature })}
      body={body ?? t('states.planGateBody')}
      action={
        canUpgrade ? (
          <Button asChild size="sm">
            <Link to="/billing?tab=plans">{t('states.planGateCta')}</Link>
          </Button>
        ) : (
          <p className="text-[13px] text-fg-subtle">{t('states.planGateAskOwner')}</p>
        )
      }
    />
  )
}
