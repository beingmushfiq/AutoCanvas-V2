import { useEffect } from 'react'
import { useTranslation } from 'react-i18next'

/**
 * Sets "<page> · AutoCanvas" and defaults authenticated workspace pages to `noindex, nofollow`
 * so private tenant routes are never indexed by search or AI crawlers.
 * Public indexable pages should call `usePageMeta({ ..., index: true })`.
 */
export function useDocumentTitle(page: string | null) {
  const { t } = useTranslation()
  useEffect(() => {
    if (page === null) return
    document.title = `${page} · ${t('app.name')}`
    let robots = document.head.querySelector('meta[name="robots"]')
    if (!robots) {
      robots = document.createElement('meta')
      robots.setAttribute('name', 'robots')
      document.head.appendChild(robots)
    }
    robots.setAttribute('content', 'noindex, nofollow')
  }, [page, t])
}
