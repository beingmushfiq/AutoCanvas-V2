import {
  ArrowUpRight,
  CalendarPlus,
  Link2,
  Megaphone,
  Palette,
  PenSquare,
  Sparkles,
} from 'lucide-react'
import { useState } from 'react'
import { useTranslation } from 'react-i18next'
import { Link } from 'react-router'
import { StaggerGrid, StaggerItem } from '../../components/motion/motion.tsx'
import { Button } from '../../components/ui/Button.tsx'
import { Card } from '../../components/ui/Card.tsx'
import { cn } from '../../lib/cn.ts'
import { useDocumentTitle } from '../../lib/hooks/useDocumentTitle.ts'
import { useSignedInUser } from '../auth/session.ts'
import { useWorkspace } from '../workspaces/workspaceStore.ts'
import { AttentionQueue } from './AttentionQueue.tsx'
import { SystemStatusCard } from './SystemStatusCard.tsx'

/**
 * Home / Morning-Desk Bento Command Center.
 * Instrument Serif greeting, studio quick-launch rail, real attention queue, and live system health.
 * Zero fabricated metrics.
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

  const studios = [
    {
      label: t('nav.modules.aiStudio.label'),
      desc: t('nav.modules.aiStudio.description'),
      to: '/ai-studio',
      icon: Sparkles,
      visible: true,
    },
    {
      label: t('nav.modules.advertising.label'),
      desc: t('nav.modules.advertising.description'),
      to: '/advertising',
      icon: Megaphone,
      visible: can('ads.view'),
    },
  ].filter((s) => s.visible)

  return (
    <div className="mx-auto w-full max-w-7xl px-4 py-7 md:px-8 md:py-9">
      {/* Editorial Morning-Desk Header */}
      <header className="mb-8 flex flex-wrap items-end justify-between gap-4 border-b border-border/70 pb-6">
        <div className="flex flex-col gap-1.5">
          <span className="inline-flex items-center gap-2 font-mono text-[11px] font-medium tracking-[0.08em] text-fg-muted uppercase">
            <span aria-hidden className="size-1.5 rounded-full bg-accent-anchor" />
            {todayLabel}
          </span>
          <h1 className="font-editorial text-[clamp(2rem,3.4vw,2.75rem)] leading-[1.08] text-fg">
            {t('home.welcomeName', { name: user.name.split(' ')[0] })}
          </h1>
          <p className="max-w-2xl text-sm leading-relaxed text-fg-muted">{t('home.intro')}</p>
        </div>

        {can('content.create') && (
          <Button asChild variant="primary">
            <Link to="/content/new">
              <PenSquare aria-hidden className="size-4" />
              {t('home.actions.create')}
            </Link>
          </Button>
        )}
      </header>

      {/* Asymmetric Bento Layout */}
      <StaggerGrid className="grid gap-5 lg:grid-cols-12">
        <div className="flex flex-col gap-5 lg:col-span-8">
          <StaggerItem>
            <Card title={t('home.quickActions')} className="studio-grid">
              <div className="grid gap-2.5 sm:grid-cols-2">
                {actions.map((action) => {
                  const Icon = action.icon
                  const label = t(`home.actions.${action.key}`)
                  const allowed = can(action.permission)
                  if (allowed) {
                    return (
                      <Link
                        key={action.key}
                        to={action.to}
                        className="group flex items-center justify-between gap-3 rounded-control border border-border bg-surface px-4 py-3 text-sm font-medium text-fg shadow-card transition-[transform,border-color,box-shadow] duration-150 hover:-translate-y-0.5 hover:border-fg/25 hover:shadow-lift"
                      >
                        <span className="flex items-center gap-3">
                          <span className="flex size-8 items-center justify-center rounded-lg bg-surface-muted text-fg transition-colors group-hover:bg-accent-soft group-hover:text-accent">
                            <Icon aria-hidden className="size-4" />
                          </span>
                          {label}
                        </span>
                        <ArrowUpRight
                          aria-hidden
                          className="size-4 text-fg-muted transition-transform duration-150 group-hover:translate-x-0.5 group-hover:-translate-y-0.5 group-hover:text-fg"
                        />
                      </Link>
                    )
                  }
                  return (
                    <Button
                      key={action.key}
                      className="h-auto justify-start px-4 py-3"
                      icon={<Icon aria-hidden className="size-4" />}
                      unavailableReason={t('home.needsPermission')}
                    >
                      {label}
                    </Button>
                  )
                })}
              </div>
            </Card>
          </StaggerItem>

          <StaggerItem>
            <AttentionQueue />
          </StaggerItem>
        </div>

        <div className="flex flex-col gap-5 lg:col-span-4">
          {studios.length > 0 && (
            <StaggerItem>
              <div className="flex flex-col gap-3">
                {studios.map((studio) => {
                  const Icon = studio.icon
                  return (
                    <Link
                      key={studio.to}
                      to={studio.to}
                      className={cn(
                        'group flex flex-col gap-2 rounded-card border border-border bg-surface p-4 shadow-card transition-[transform,border-color,box-shadow] duration-150 hover:-translate-y-0.5 hover:border-accent/40 hover:shadow-lift',
                      )}
                    >
                      <div className="flex items-center justify-between">
                        <span className="inline-flex size-8 items-center justify-center rounded-lg bg-accent-soft text-accent">
                          <Icon aria-hidden className="size-4" />
                        </span>
                        <ArrowUpRight
                          aria-hidden
                          className="size-4 text-fg-muted transition-transform group-hover:translate-x-0.5 group-hover:-translate-y-0.5 group-hover:text-accent"
                        />
                      </div>
                      <span className="text-sm font-semibold text-fg">{studio.label}</span>
                      <span className="text-xs leading-relaxed text-fg-muted">{studio.desc}</span>
                    </Link>
                  )
                })}
              </div>
            </StaggerItem>
          )}

          <StaggerItem>
            <SystemStatusCard />
          </StaggerItem>
        </div>
      </StaggerGrid>
    </div>
  )
}
