import { Bell, ChevronDown, CircleUser, Menu as MenuIcon, Plus, Search } from 'lucide-react'
import { useTranslation } from 'react-i18next'
import { Button } from '../../components/ui/Button.tsx'
import { IconButton } from '../../components/ui/IconButton.tsx'
import { ThemeToggle } from '../theme/ThemeToggle.tsx'

interface TopBarProps {
  onOpenMobileNav: () => void
  onOpenCommandPalette: () => void
}

/**
 * Workspace, brand, create, notifications and account controls stay visible but explain they
 * need sign-in (Stage 2) instead of pretending to work (Design.md "no false affordances").
 */
export function TopBar({ onOpenMobileNav, onOpenCommandPalette }: TopBarProps) {
  const { t } = useTranslation()
  const needsSignIn = t('topBar.needsSignIn')
  const isMac = typeof navigator !== 'undefined' && /mac/i.test(navigator.platform)

  return (
    <header className="flex h-14 shrink-0 items-center gap-2 border-b border-border bg-surface px-3 md:px-4">
      <IconButton
        className="md:hidden"
        label={t('nav.openMenu')}
        icon={<MenuIcon aria-hidden className="size-5" />}
        onClick={onOpenMobileNav}
      />

      <div className="flex min-w-0 items-center gap-1">
        <Button
          variant="ghost"
          size="sm"
          unavailableReason={needsSignIn}
          hintAlign="start"
          className="max-w-44"
          aria-label={`${t('topBar.workspace')}: ${t('topBar.noWorkspace')}`}
        >
          <span className="truncate">{t('topBar.noWorkspace')}</span>
          <ChevronDown aria-hidden className="size-4 text-fg-muted" />
        </Button>
        <span aria-hidden className="hidden text-fg-muted sm:inline">
          /
        </span>
        <Button
          variant="ghost"
          size="sm"
          unavailableReason={needsSignIn}
          className="hidden sm:inline-flex"
        >
          {t('topBar.allBrands')}
          <ChevronDown aria-hidden className="size-4 text-fg-muted" />
        </Button>
      </div>

      <div className="flex flex-1 justify-center px-2">
        <button
          type="button"
          onClick={onOpenCommandPalette}
          aria-keyshortcuts={isMac ? 'Meta+K' : 'Control+K'}
          className="flex h-9 w-full max-w-md min-w-0 items-center gap-2 overflow-hidden rounded-control border border-border bg-surface-muted px-3 text-sm text-fg-muted hover:text-fg"
        >
          <Search aria-hidden className="size-4" />
          <span className="hidden flex-1 truncate text-start sm:inline">{t('topBar.search')}</span>
          <kbd className="hidden rounded border border-border bg-surface px-1.5 font-sans text-xs sm:inline">
            {isMac ? '⌘K' : 'Ctrl K'}
          </kbd>
          <span className="sr-only sm:hidden">{t('topBar.search')}</span>
        </button>
      </div>

      <div className="flex items-center gap-1.5">
        <Button
          variant="primary"
          size="sm"
          icon={<Plus aria-hidden className="size-4" />}
          unavailableReason={needsSignIn}
          hintAlign="end"
          className="hidden sm:inline-flex"
        >
          {t('topBar.create')}
        </Button>
        <IconButton
          label={t('topBar.notifications')}
          icon={<Bell aria-hidden className="size-5" />}
          unavailableReason={needsSignIn}
          hintAlign="end"
        />
        <div className="hidden sm:block">
          <ThemeToggle />
        </div>
        <IconButton
          label={t('topBar.account')}
          icon={<CircleUser aria-hidden className="size-5" />}
          unavailableReason={needsSignIn}
          hintAlign="end"
        />
      </div>
    </header>
  )
}
