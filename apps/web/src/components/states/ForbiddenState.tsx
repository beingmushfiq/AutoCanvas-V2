import { ShieldOff } from 'lucide-react'
import { useTranslation } from 'react-i18next'
import { EmptyState } from './EmptyState.tsx'

export function ForbiddenState({ body }: { body?: string }) {
  const { t } = useTranslation()
  return (
    <EmptyState
      icon={ShieldOff}
      title={t('states.forbiddenTitle')}
      body={body ?? t('states.forbiddenBody')}
    />
  )
}
