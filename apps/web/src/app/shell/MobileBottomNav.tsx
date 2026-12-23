import { CalendarDays, House, Inbox, Menu, Sparkles } from 'lucide-react'
import { useTranslation } from 'react-i18next'
import { NavLink, useLocation } from 'react-router'
import { cn } from '../../lib/cn.ts'

interface MobileBottomNavProps {
  onOpenMore: () => void
  moreOpen: boolean
}

const primaryTabs = [
  { key: 'home', path: '/home', icon: House },
  { key: 'calendar', path: '/calendar', icon: CalendarDays },
  { key: 'studio', path: '/ai-studio', icon: Sparkles },
  { key: 'inbox', path: '/inbox', icon: Inbox },
] as const

/** Bottom tab bar on phones (<768px): the daily screens, plus More for every module. */
export function MobileBottomNav({ onOpenMore, moreOpen }: MobileBottomNavProps) {
  const { t } = useTranslation()
  const { pathname } = useLocation()

  return (
    <nav
      aria-label={t('mobileNav.label')}
      className="safe-pb fixed inset-x-0 bottom-0 z-30 border-t border-border bg-surface md:hidden"
    >
      <div className="grid h-15 grid-cols-5 items-center px-1">
        {primaryTabs.map((tab) => {
          const active = pathname === tab.path || pathname.startsWith(`${tab.path}/`)
          const Icon = tab.icon
          return (
            <NavLink
              key={tab.key}
              to={tab.path}
              className={cn(
                'relative flex h-full flex-col items-center justify-center gap-0.5 text-[11px] font-medium transition-colors',
                active ? 'text-fg' : 'text-fg-muted hover:text-fg',
              )}
            >
              {active && (
                <span
                  aria-hidden
                  className="absolute top-0 h-0.5 w-8 rounded-full bg-accent-anchor"
                />
              )}
              <Icon aria-hidden className={cn('size-[19px]', active && 'text-accent')} />
              <span className="truncate">{t(`mobileNav.${tab.key}`)}</span>
            </NavLink>
          )
        })}
        <button
          type="button"
          onClick={onOpenMore}
          aria-expanded={moreOpen}
          className={cn(
            'relative flex h-full flex-col items-center justify-center gap-0.5 text-[11px] font-medium transition-colors',
            moreOpen ? 'text-fg' : 'text-fg-muted hover:text-fg',
          )}
        >
          <Menu aria-hidden className={cn('size-[19px]', moreOpen && 'text-accent')} />
          <span>{t('mobileNav.more')}</span>
        </button>
      </div>
    </nav>
  )
}
