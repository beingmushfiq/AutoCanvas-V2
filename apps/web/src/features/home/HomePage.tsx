import { ArrowRight, CalendarPlus, Link2, Palette, PenSquare } from 'lucide-react'
import { useState } from 'react'
import { useTranslation } from 'react-i18next'
import { Link } from 'react-router'
import { PageHeader } from '../../app/pages/PageHeader.tsx'
import { Button } from '../../components/ui/Button.tsx'
import { Card } from '../../components/ui/Card.tsx'
import { useDocumentTitle } from '../../lib/hooks/useDocumentTitle.ts'
import { useSignedInUser } from '../auth/session.ts'
import { useWorkspace } from '../workspaces/workspaceStore.ts'
import { AttentionQueue } from './AttentionQueue.tsx'
import { SystemStatusCard } from './SystemStatusCard.tsx'

/**
 * Home: what needs you now and what's coming up (real counts only), with quick actions and system
 * health beside them. Nothing here is estimated.
 */
export function HomePage() {
  const { t } = useTranslation()
  const user = useSignedInUser()
  const { can } = useWorkspace()
  useDocumentTitle(t('home.title'))

  const [todayLabel] = useState(() =>
    new Intl.DateTimeFormat(undefined, {
      weekday: 'long',
      month: 'short',
      day: 'numeric',
    }).format(new Date()),
  )

  const actions = [
    { key: 'create', icon: PenSquare, to: '/content/new', permission: 'content.create' },
    {
      key: 'connect',
      icon: Link2,
      to: '/settings?tab=connections',
      permission: 'connection.manage',
    },
    { key: 'addBrand', icon: Palette, to: '/brands?create=1', permission: 'brand.manage' },
    { key: 'campaign', icon: CalendarPlus, to: '/calendar', permission: 'brand.view' },
  ] as const

  return (
    <div className="page-frame">
      <PageHeader
        title={t('home.welcomeName', { name: user.name.split(' ')[0] })}
        description={`${todayLabel} · ${t('home.intro')}`}
        actions={
          can('content.create') ? (
            <Button asChild variant="primary" size="sm">
              <Link to="/content/new">
                <PenSquare aria-hidden className="size-4" />
                {t('home.actions.create')}
              </Link>
            </Button>
          ) : undefined
        }
      />

      <div className="grid items-start gap-5 lg:grid-cols-12">
        <div className="flex flex-col gap-5 lg:col-span-8">
          <AttentionQueue />
        </div>

        <div className="flex flex-col gap-5 lg:col-span-4">
          <Card title={t('home.quickActions')}>
            <ul className="-mx-2 -my-1 flex flex-col">
              {actions.map((action) => {
                const Icon = action.icon
                const label = t(`home.actions.${action.key}`)
                return (
                  <li key={action.key}>
                    {can(action.permission) ? (
                      <Link
                        to={action.to}
                        className="group flex h-9 items-center gap-2.5 rounded-control px-2 text-[13px] font-medium text-fg hover:bg-surface-muted"
                      >
                        <Icon aria-hidden className="size-4 text-fg-subtle group-hover:text-fg" />
                        <span className="flex-1">{label}</span>
                        <ArrowRight
                          aria-hidden
                          className="size-3.5 text-fg-subtle opacity-0 transition-opacity group-hover:opacity-100 rtl:-scale-x-100"
                        />
                      </Link>
                    ) : (
                      <Button
                        variant="ghost"
                        className="h-9 w-full justify-start px-2 text-[13px]"
                        icon={<Icon aria-hidden className="size-4" />}
                        unavailableReason={t('home.needsPermission')}
                      >
                        {label}
                      </Button>
                    )}
                  </li>
                )
              })}
            </ul>
          </Card>
          <SystemStatusCard />
        </div>
      </div>
    </div>
  )
}
