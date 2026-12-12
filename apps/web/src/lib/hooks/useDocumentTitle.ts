import { useEffect } from 'react'
import { useTranslation } from 'react-i18next'

/** Sets "<page> · AutoCanvas" so tabs and screen-reader page announcements are meaningful. */
export function useDocumentTitle(page: string) {
  const { t } = useTranslation()
  useEffect(() => {
    document.title = `${page} · ${t('app.name')}`
  }, [page, t])
}
