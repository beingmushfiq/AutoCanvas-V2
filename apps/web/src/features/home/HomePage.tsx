import { BellRing, CalendarPlus, Link2, PenSquare, Palette } from 'lucide-react'
import { useTranslation } from 'react-i18next'
import { Link } from 'react-router'
import { EmptyState } from '../../components/states/EmptyState.tsx'
import { Button } from '../../components/ui/Button.tsx'
import { Card } from '../../components/ui/Card.tsx'
import { PageHeader } from '../../app/pages/PageHeader.tsx'
import { useDocumentTitle } from '../../lib/hooks/useDocumentTitle.ts'
import { useSignedInUser } from '../auth/session.ts'
import { useWorkspace } from '../workspaces/workspaceStore.ts'
import { SystemStatusCard } from './SystemStatusCard.tsx'

/** Home / Command Center (Design.md §4.1). Shows no fabricated metrics. */
export function HomePage() {
  const { t } = useTranslation()
  const user = useSignedInUser()
  const { can } = useWorkspace()
  useDocumentTitle(t('home.title'))

  const actions = [
    { key: 'create', icon: PenSquare, stage: 5 },
    {
      key: 'connect',
      icon: Link2,
      to: '/settings?tab=connections',
      permission: 'connection.manage',
    },
    { key: 'addBrand', icon: Palette, to: '/brands?create=1', permission: 'brand.manage' },
    { key: 'campaign', icon: CalendarPlus, stage: 5 },
  ] as const satisfies readonly {
    key: string
    icon: unknown
    stage?: number
    to?: string
    permission?: string
  }[]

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
              {actions.map((action) => {
                const Icon = action.icon
                const label = t(`home.actions.${action.key}`)
                if ('to' in action && can(action.permission)) {
                  return (
                    <Button key={action.key} asChild className="justify-start">
                      <Link to={action.to}>
                        <Icon aria-hidden className="size-4" />
                        {label}
                      </Link>
                    </Button>
                  )
                }
                return (
                  <Button
                    key={action.key}
                    className="justify-start"
                    icon={<Icon aria-hidden className="size-4" />}
                    unavailableReason={
                      'stage' in action
                        ? t('home.actionUnavailable', {
                            stage: t('placeholder.stage', { number: action.stage }),
                          })
                        : t('home.needsPermission')
                    }
                  >
                    {label}
                  </Button>
                )
              })}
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
