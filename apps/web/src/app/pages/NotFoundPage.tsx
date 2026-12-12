import { SearchX } from 'lucide-react'
import { useTranslation } from 'react-i18next'
import { Link } from 'react-router'
import { EmptyState } from '../../components/states/EmptyState.tsx'
import { Button } from '../../components/ui/Button.tsx'
import { useDocumentTitle } from '../../lib/hooks/useDocumentTitle.ts'

export function NotFoundPage() {
  const { t } = useTranslation()
  useDocumentTitle(t('states.notFoundTitle'))
  return (
    <div className="px-4 py-16">
      <EmptyState
        icon={SearchX}
        title={t('states.notFoundTitle')}
        body={t('states.notFoundBody')}
        action={
          <Button asChild variant="secondary">
            <Link to="/home">{t('placeholder.goHome')}</Link>
          </Button>
        }
      />
    </div>
  )
}
