import { useTranslation } from 'react-i18next'
import { StatusBadge } from '../../components/ui/StatusBadge.tsx'
import type { ContentStatus, Destination } from './contentApi.ts'

const contentTone: Record<ContentStatus, 'success' | 'warning' | 'danger' | 'info' | 'pending'> = {
  draft: 'info',
  in_review: 'warning',
  changes_requested: 'warning',
  approved: 'success',
  scheduled: 'info',
  publishing: 'pending',
  published: 'success',
  partially_published: 'warning',
  failed: 'danger',
  cancelled: 'info',
}
const destinationTone: Record<
  Destination['status'],
  'success' | 'warning' | 'danger' | 'info' | 'pending'
> = {
  scheduled: 'info',
  publishing: 'pending',
  provider_processing: 'pending',
  published: 'success',
  failed: 'danger',
  unknown_outcome: 'warning',
  needs_reauthorization: 'warning',
  cancelled: 'info',
}

export function ContentStatusBadge({ status }: { status: ContentStatus }) {
  const { t } = useTranslation()
  return <StatusBadge tone={contentTone[status]}>{t(`content.status.${status}`)}</StatusBadge>
}

export function DestinationStatusBadge({ status }: { status: Destination['status'] }) {
  const { t } = useTranslation()
  return (
    <StatusBadge tone={destinationTone[status]}>
      {t(`content.destinationStatus.${status}`)}
    </StatusBadge>
  )
}
