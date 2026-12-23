import { Menu as MenuIcon, Plus, Search } from 'lucide-react'
import { Link } from 'react-router'
import { useWorkspace } from '../../features/workspaces/workspaceStore.ts'
import { useTranslation } from 'react-i18next'
import { Button } from '../../components/ui/Button.tsx'
import { IconButton } from '../../components/ui/IconButton.tsx'
import { AccountMenu } from '../../features/account/AccountMenu.tsx'
import { BrandSelector } from '../../features/brands/BrandSelector.tsx'
import { NotificationsMenu } from '../../features/notifications/NotificationsMenu.tsx'
import { WorkspaceSwitcher } from '../../features/workspaces/WorkspaceSwitcher.tsx'

interface TopBarProps {
  onOpenMobileNav: () => void
  onOpenCommandPalette: () => void
  onOpenShortcuts: () => void
}

/**
 * The top bar: where you are (workspace / brand), search and commands, Create, notifications and
 * the account menu (which also holds theme and keyboard shortcuts).
 */
export function TopBar({ onOpenMobileNav, onOpenCommandPalette, onOpenShortcuts }: TopBarProps) {
  const { t } = useTranslation()
  const { can } = useWorkspace()
  const isMac = typeof navigator !== 'undefined' && /mac/i.test(navigator.platform)

  return (
    <header className="sticky top-0 z-20 flex h-12 shrink-0 items-center gap-2 border-b border-border bg-canvas px-3 md:px-4">
      <IconButton
        className="md:hidden"
        label={t('nav.openMenu')}
        icon={<MenuIcon aria-hidden className="size-5" />}
        onClick={onOpenMobileNav}
      />

      <div className="flex shrink-0 items-center gap-1.5">
        <WorkspaceSwitcher />
        <span aria-hidden className="hidden text-fg-subtle/60 sm:inline">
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
          className="group flex h-8 w-full max-w-md min-w-0 items-center gap-2 overflow-hidden rounded-control border border-border bg-surface px-2.5 text-[13px] text-fg-subtle transition-colors hover:border-border-strong hover:text-fg-muted"
        >
          <Search aria-hidden className="size-3.5 shrink-0" />
          <span className="hidden flex-1 truncate text-start xl:inline">{t('topBar.search')}</span>
          <kbd className="ms-auto hidden rounded border border-border bg-surface-muted px-1.5 py-px font-mono text-[10px] text-fg-subtle sm:inline">
            {isMac ? '⌘K' : 'Ctrl K'}
          </kbd>
          <span className="sr-only xl:hidden">{t('topBar.search')}</span>
        </button>
      </div>

      <div className="flex items-center gap-1.5">
        {can('content.create') ? (
          <Button
            asChild
            variant="primary"
            size="sm"
            className="hidden sm:inline-flex"
            data-tour="create"
          >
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
        <NotificationsMenu />
        <AccountMenu onOpenShortcuts={onOpenShortcuts} />
      </div>
    </header>
  )
}
