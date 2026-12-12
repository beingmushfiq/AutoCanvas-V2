import { Construction } from 'lucide-react'
import { useTranslation } from 'react-i18next'
import { Link } from 'react-router'
import { EmptyState } from '../../components/states/EmptyState.tsx'
import { Button } from '../../components/ui/Button.tsx'
import { PageHeader } from '../../app/pages/PageHeader.tsx'
import { useDocumentTitle } from '../../lib/hooks/useDocumentTitle.ts'
import type { AppModule } from '../../app/navigation.ts'

/** Honest page for a module that is planned but not built. Nothing is simulated. */
export function ModulePlaceholderPage({ module }: { module: AppModule }) {
  const { t } = useTranslation()
  const label = t(`nav.modules.${module.id}.label`)
  useDocumentTitle(label)

  const stage =
    module.plannedStage === 'later' || module.plannedStage === null
      ? t('placeholder.later')
      : t('placeholder.stage', { number: module.plannedStage })

  return (
    <div className="mx-auto w-full max-w-6xl px-4 py-6 md:px-8 md:py-8">
      <PageHeader title={label} description={t(`nav.modules.${module.id}.description`)} />
      <div className="rounded-card border border-dashed border-border bg-surface">
        <EmptyState
          icon={Construction}
          title={t('placeholder.notBuilt', { module: label })}
          body={`${t('placeholder.body')} ${t('placeholder.plannedIn', { stage })}.`}
          action={
            <Button asChild variant="secondary">
              <Link to="/home">{t('placeholder.goHome')}</Link>
            </Button>
          }
        />
      </div>
    </div>
  )
}
