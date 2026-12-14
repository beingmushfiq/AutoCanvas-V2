import { useEffect } from 'react'
import { useTranslation } from 'react-i18next'

/** Sets "<page> · AutoCanvas" so tabs and screen-reader page announcements are meaningful. Null leaves it to the parent page. */
export function useDocumentTitle(page: string | null) {
  const { t } = useTranslation()
  useEffect(() => {
    if (page !== null) document.title = `${page} · ${t('app.name')}`
  }, [page, t])
}
