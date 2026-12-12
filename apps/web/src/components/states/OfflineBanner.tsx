import { WifiOff } from 'lucide-react'
import { useTranslation } from 'react-i18next'
import { useOnline } from '../../lib/hooks/useOnline.ts'

export function OfflineBanner() {
  const { t } = useTranslation()
  const online = useOnline()
  if (online) return null
  return (
    <div
      role="status"
      className="flex items-center justify-center gap-2 bg-warning px-4 py-2 text-sm font-medium text-white dark:text-canvas"
    >
      <WifiOff aria-hidden className="size-4" />
      {t('states.offline')}
    </div>
  )
}
