import { BellRing, CalendarPlus, Link2, PenSquare, Palette } from 'lucide-react'
import { useTranslation } from 'react-i18next'
import { EmptyState } from '../../components/states/EmptyState.tsx'
import { Button } from '../../components/ui/Button.tsx'
import { Card } from '../../components/ui/Card.tsx'
import { PageHeader } from '../../app/pages/PageHeader.tsx'
import { useDocumentTitle } from '../../lib/hooks/useDocumentTitle.ts'
import { useSignedInUser } from '../auth/session.ts'
import { SystemStatusCard } from './SystemStatusCard.tsx'

/** Home / Command Center (Design.md §4.1). Shows no fabricated metrics. */
export function HomePage() {
  const { t } = useTranslation()
  const user = useSignedInUser()
  useDocumentTitle(t('home.title'))

  const actions = [
    { key: 'create', icon: PenSquare, stage: 5 },
    { key: 'connect', icon: Link2, stage: 4 },
    { key: 'addBrand', icon: Palette, stage: 3 },
    { key: 'campaign', icon: CalendarPlus, stage: 5 },
  ] as const

  return (
    <div className="mx-auto w-full max-w-6xl px-4 py-6 md:px-8 md:py-8">
      <PageHeader
        title={t('home.welcomeName', { name: user.name.split(' ')[0] })}
        description={t('home.intro')}
      />
      <div className="grid gap-5 lg:grid-cols-3">
        <div className="flex flex-col gap-5 lg:col-span-2">
          <Card title={t('home.quickActions')}>
            <div className="grid gap-2 sm:grid-cols-2">
              {actions.map(({ key, icon: Icon, stage }) => (
                <Button
                  key={key}
                  className="justify-start"
                  icon={<Icon aria-hidden className="size-4" />}
                  unavailableReason={t('home.actionUnavailable', {
                    stage: t('placeholder.stage', { number: stage }),
                  })}
                >
                  {t(`home.actions.${key}`)}
                </Button>
              ))}
            </div>
          </Card>
          <Card title={t('home.attention')}>
            <EmptyState
              headingLevel={3}
              icon={BellRing}
              title={t('home.attentionEmptyTitle')}
              body={t('home.attentionEmptyBody')}
            />
          </Card>
        </div>
        <SystemStatusCard />
      </div>
    </div>
  )
}
