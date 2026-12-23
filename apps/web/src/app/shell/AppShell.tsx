import { MotionConfig } from 'motion/react'
import { PanelLeftClose, PanelLeftOpen } from 'lucide-react'
import { useState } from 'react'
import { useTranslation } from 'react-i18next'
import { Outlet, useLocation } from 'react-router'
import { PageTransition } from '../../components/motion/motion.tsx'
import { OfflineBanner } from '../../components/states/OfflineBanner.tsx'
import { IconButton } from '../../components/ui/IconButton.tsx'
import { MobileSheet } from '../../components/ui/MobileSheet.tsx'
import { AccountBanners } from '../../features/account/AccountBanners.tsx'
import { cn } from '../../lib/cn.ts'
import { useMediaQuery } from '../../lib/hooks/useMediaQuery.ts'
import { readStored, writeStored } from '../../lib/storage.ts'
import { PwaStatusPrompt } from '../pwa/PwaStatusPrompt.tsx'
import { ThemePreferenceSync } from '../theme/ThemePreferenceSync.tsx'
import { ThemeToggle } from '../theme/ThemeToggle.tsx'
import { BrandMark } from './BrandMark.tsx'
import { CommandPalette } from './CommandPalette.tsx'
import { KeyboardShortcutsModal } from './KeyboardShortcutsModal.tsx'
import { MobileBottomNav } from './MobileBottomNav.tsx'
import { SidebarNav } from './SidebarNav.tsx'
import { TopBar } from './TopBar.tsx'
import { useBrandAccent } from './useBrandAccent.ts'

const SIDEBAR_KEY = 'autocanvas.sidebar'

/**
 * Editorial Studio responsive app shell:
 *  < 768px      thumb-zone MobileBottomNav + Vaul bottom sheet for all modules
 *  768–1023px   72px architectural icon rail
 *  ≥ 1024px     248px collapsible sidebar with layoutId active anchor
 */
export function AppShell() {
  const { t } = useTranslation()
  const { pathname } = useLocation()
  const isWide = useMediaQuery('(min-width: 1024px)')
  const [collapsed, setCollapsed] = useState(() => readStored(SIDEBAR_KEY) === 'collapsed')
  const [mobileNavOpen, setMobileNavOpen] = useState(false)
  const [paletteOpen, setPaletteOpen] = useState(false)
  const [shortcutsOpen, setShortcutsOpen] = useState(false)
  const expanded = isWide && !collapsed
  useBrandAccent()

  const toggleCollapsed = () => {
    setCollapsed((value) => {
      writeStored(SIDEBAR_KEY, value ? 'expanded' : 'collapsed')
      return !value
    })
  }

  return (
    <MotionConfig reducedMotion="user">
      <div className="flex h-dvh flex-col bg-canvas text-fg">
        <a
          href="#main"
          className="sr-only z-50 rounded-control bg-ink-btn px-3 py-2 text-ink-btn-fg focus:not-sr-only focus:fixed focus:start-3 focus:top-3"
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
                'flex h-14 shrink-0 items-center border-b border-border/60',
                expanded ? 'px-5' : 'justify-center',
              )}
            >
              <BrandMark expanded={expanded} />
            </div>
            <div className="min-h-0 flex-1 overflow-y-auto">
              <SidebarNav expanded={expanded} layoutNamespace="desktop-sidebar" />
            </div>
            {isWide && (
              <div
                className={cn(
                  'flex border-t border-border/70 p-2.5',
                  expanded ? 'justify-between px-3.5' : 'justify-center',
                )}
              >
                {expanded && (
                  <span className="self-center font-mono text-[10px] tracking-[0.08em] text-fg-muted/70 uppercase">
                    Studio
                  </span>
                )}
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
              onOpenShortcuts={() => setShortcutsOpen(true)}
            />
            <main
              id="main"
              tabIndex={-1}
              className="min-h-0 flex-1 overflow-y-auto pb-20 outline-none md:pb-0"
            >
              <div className="flex w-full max-w-[1440px] flex-col gap-2 px-4 pt-4 empty:hidden md:px-7 xl:px-9">
                <AccountBanners />
              </div>
              <PageTransition key={pathname}>
                <Outlet />
              </PageTransition>
            </main>
          </div>
        </div>

        <MobileBottomNav onOpenMore={() => setMobileNavOpen(true)} moreOpen={mobileNavOpen} />

        <MobileSheet
          open={mobileNavOpen}
          onOpenChange={setMobileNavOpen}
          title={t('mobileNav.allModules')}
          description={t('app.name')}
        >
          <div className="flex flex-col gap-3">
            <SidebarNav
              expanded
              layoutNamespace="mobile-sheet"
              onNavigate={() => setMobileNavOpen(false)}
            />
            <div className="flex items-center justify-between border-t border-border px-3 pt-3 sm:hidden">
              <span className="text-xs font-medium text-fg-muted">{t('theme.label')}</span>
              <ThemeToggle />
            </div>
          </div>
        </MobileSheet>

        <CommandPalette open={paletteOpen} onOpenChange={setPaletteOpen} />
        <KeyboardShortcutsModal open={shortcutsOpen} onOpenChange={setShortcutsOpen} />
        <PwaStatusPrompt />
        <ThemePreferenceSync />
      </div>
    </MotionConfig>
  )
}
