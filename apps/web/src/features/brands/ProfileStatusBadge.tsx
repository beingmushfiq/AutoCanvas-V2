import { useTranslation } from 'react-i18next'
import { StatusBadge } from '../../components/ui/StatusBadge.tsx'
import type { Brand } from './brandsApi.ts'

export function ProfileStatusBadge({ brand }: { brand: Brand }) {
  const { t } = useTranslation()
  if (brand.status === 'archived')
    return <StatusBadge tone="info">{t('brands.status.archived')}</StatusBadge>
  if (!brand.approved_profile)
    return <StatusBadge tone="warning">{t('brands.status.notApproved')}</StatusBadge>
  if (brand.draft_profile)
    return (
      <StatusBadge tone="info">
        {t('brands.status.draftPending', { version: brand.approved_profile.version })}
      </StatusBadge>
    )
  return (
    <StatusBadge tone="success">
      {t('brands.status.approved', { version: brand.approved_profile.version })}
    </StatusBadge>
  )
}
