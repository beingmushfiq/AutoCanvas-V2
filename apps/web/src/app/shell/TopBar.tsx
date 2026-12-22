import { Keyboard, Menu as MenuIcon, Plus, Search } from 'lucide-react'
import { Link } from 'react-router'
import { useWorkspace } from '../../features/workspaces/workspaceStore.ts'
import { useTranslation } from 'react-i18next'
import { Button } from '../../components/ui/Button.tsx'
import { IconButton } from '../../components/ui/IconButton.tsx'
import { AccountMenu } from '../../features/account/AccountMenu.tsx'
import { BrandSelector } from '../../features/brands/BrandSelector.tsx'
import { NotificationsMenu } from '../../features/notifications/NotificationsMenu.tsx'
import { WorkspaceSwitcher } from '../../features/workspaces/WorkspaceSwitcher.tsx'
import { ThemeToggle } from '../theme/ThemeToggle.tsx'

interface TopBarProps {
  onOpenMobileNav: () => void
  onOpenCommandPalette: () => void
  onOpenShortcuts: () => void
}

/**
 * Frosted Editorial Studio top bar with workspace/brand breadcrumbs, tactile Cmd+K trigger,
 * quick-create ink CTA, keyboard shortcuts guide, notifications, theme toggle and account menu.
 */
export function TopBar({ onOpenMobileNav, onOpenCommandPalette, onOpenShortcuts }: TopBarProps) {
  const { t } = useTranslation()
  const { can } = useWorkspace()
  const isMac = typeof navigator !== 'undefined' && /mac/i.test(navigator.platform)

  return (
    <header className="surface-glass sticky top-0 z-20 flex h-14 shrink-0 items-center gap-2 border-b border-border/80 px-3 md:px-5">
      <IconButton
        className="md:hidden"
        label={t('nav.openMenu')}
        icon={<MenuIcon aria-hidden className="size-5" />}
        onClick={onOpenMobileNav}
      />

      <div className="flex shrink-0 items-center gap-1.5">
        <WorkspaceSwitcher />
        <span aria-hidden className="hidden text-border sm:inline">
          /
        </span>
        {can('brand.view') && (
          <div className="hidden sm:block">
            <BrandSelector />
          </div>
        )}
      </div>

      <div className="flex min-w-0 flex-1 justify-center px-2">
        <button
          type="button"
          onClick={onOpenCommandPalette}
          aria-keyshortcuts={isMac ? 'Meta+K' : 'Control+K'}
          className="group flex h-8.5 w-full max-w-md min-w-0 items-center gap-2 overflow-hidden rounded-control border border-border/90 bg-surface/80 px-3 text-[13px] text-fg-muted shadow-card transition-colors hover:border-fg/25 hover:text-fg"
        >
          <Search
            aria-hidden
            className="size-3.5 shrink-0 text-fg-muted transition-colors group-hover:text-accent"
          />
          <span className="hidden flex-1 truncate text-start xl:inline">{t('topBar.search')}</span>
          <kbd className="hidden rounded border border-border bg-surface-muted px-1.5 py-0.5 font-mono text-[10px] font-medium text-fg-muted sm:inline">
            {isMac ? '⌘K' : 'Ctrl K'}
          </kbd>
          <span className="sr-only xl:hidden">{t('topBar.search')}</span>
        </button>
      </div>

      <div className="flex items-center gap-1.5">
        {can('content.create') ? (
          <Button asChild variant="primary" size="sm" className="hidden sm:inline-flex">
            <Link to="/content/new">
              <Plus aria-hidden className="size-3.5" />
              {t('topBar.create')}
            </Link>
          </Button>
        ) : (
          <Button
            variant="primary"
            size="sm"
            icon={<Plus aria-hidden className="size-3.5" />}
            unavailableReason={t('topBar.createNoPermission')}
            hintAlign="end"
            className="hidden sm:inline-flex"
          >
            {t('topBar.create')}
          </Button>
        )}
        <IconButton
          size="sm"
          label={t('shortcuts.openHint')}
          icon={<Keyboard aria-hidden className="size-4" />}
          onClick={onOpenShortcuts}
          className="hidden lg:inline-flex"
        />
        <NotificationsMenu />
        <div className="hidden sm:block">
          <ThemeToggle />
        </div>
        <AccountMenu />
      </div>
    </header>
  )
}
