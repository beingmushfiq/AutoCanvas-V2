import { PanelLeftClose, PanelLeftOpen } from 'lucide-react'
import { useState } from 'react'
import { useTranslation } from 'react-i18next'
import { Outlet } from 'react-router'
import { OfflineBanner } from '../../components/states/OfflineBanner.tsx'
import { AccountBanners } from '../../features/account/AccountBanners.tsx'
import { Dialog } from '../../components/ui/Dialog.tsx'
import { IconButton } from '../../components/ui/IconButton.tsx'
import { cn } from '../../lib/cn.ts'
import { useMediaQuery } from '../../lib/hooks/useMediaQuery.ts'
import { readStored, writeStored } from '../../lib/storage.ts'
import { ThemePreferenceSync } from '../theme/ThemePreferenceSync.tsx'
import { ThemeToggle } from '../theme/ThemeToggle.tsx'
import { CommandPalette } from './CommandPalette.tsx'
import { SidebarNav } from './SidebarNav.tsx'
import { TopBar } from './TopBar.tsx'

const SIDEBAR_KEY = 'autocanvas.sidebar'

/**
 * Responsive app shell (Design.md §3, §7):
 *  < 768px      navigation in a slide-over drawer
 *  768–1023px   72px icon rail
 *  ≥ 1024px     248px sidebar, collapsible to the rail (remembered)
 */
export function AppShell() {
  const { t } = useTranslation()
  const isWide = useMediaQuery('(min-width: 1024px)')
  const [collapsed, setCollapsed] = useState(() => readStored(SIDEBAR_KEY) === 'collapsed')
  const [mobileNavOpen, setMobileNavOpen] = useState(false)
  const [paletteOpen, setPaletteOpen] = useState(false)
  const expanded = isWide && !collapsed

  const toggleCollapsed = () => {
    setCollapsed((value) => {
      writeStored(SIDEBAR_KEY, value ? 'expanded' : 'collapsed')
      return !value
    })
  }

  return (
    <div className="flex h-dvh flex-col bg-canvas text-fg">
      <a
        href="#main"
        className="sr-only z-50 rounded-control bg-accent px-3 py-2 text-accent-contrast focus:not-sr-only focus:fixed focus:start-3 focus:top-3"
      >
        {t('app.skipToContent')}
      </a>
      <OfflineBanner />
      <div className="flex min-h-0 flex-1">
        <aside
          className={cn(
            'hidden shrink-0 flex-col border-e border-border bg-surface transition-[width] duration-200 md:flex',
            expanded ? 'w-[248px]' : 'w-[72px]',
          )}
        >
          <div
            className={cn(
              'flex h-14 shrink-0 items-center gap-2',
              expanded ? 'px-5' : 'justify-center',
            )}
          >
            <span
              aria-hidden
              className="flex size-7 items-center justify-center rounded-lg bg-accent text-sm font-bold text-accent-contrast"
            >
              A
            </span>
            {expanded && <span className="font-semibold">{t('app.name')}</span>}
          </div>
          <div className="min-h-0 flex-1 overflow-y-auto">
            <SidebarNav expanded={expanded} />
          </div>
          {isWide && (
            <div
              className={cn(
                'flex border-t border-border p-3',
                expanded ? 'justify-end' : 'justify-center',
              )}
            >
              <IconButton
                size="sm"
                label={expanded ? t('nav.collapse') : t('nav.expand')}
                aria-expanded={expanded}
                icon={
                  expanded ? (
                    <PanelLeftClose aria-hidden className="size-4 rtl:-scale-x-100" />
                  ) : (
                    <PanelLeftOpen aria-hidden className="size-4 rtl:-scale-x-100" />
                  )
                }
                onClick={toggleCollapsed}
              />
            </div>
          )}
        </aside>

        <div className="flex min-w-0 flex-1 flex-col">
          <TopBar
            onOpenMobileNav={() => setMobileNavOpen(true)}
            onOpenCommandPalette={() => setPaletteOpen(true)}
          />
          <main id="main" tabIndex={-1} className="min-h-0 flex-1 overflow-y-auto outline-none">
            <div className="mx-auto flex w-full max-w-6xl flex-col gap-2 px-4 pt-4 empty:hidden md:px-8">
              <AccountBanners />
            </div>
            <Outlet />
          </main>
        </div>
      </div>

      <Dialog
        variant="drawer-start"
        open={mobileNavOpen}
        onOpenChange={setMobileNavOpen}
        title={t('app.name')}
        className="p-0"
      >
        <div className="-mx-5 flex flex-col gap-4">
          <SidebarNav expanded onNavigate={() => setMobileNavOpen(false)} />
          <div className="px-5 sm:hidden">
            <ThemeToggle />
          </div>
        </div>
      </Dialog>

      <CommandPalette open={paletteOpen} onOpenChange={setPaletteOpen} />
      <ThemePreferenceSync />
    </div>
  )
}
