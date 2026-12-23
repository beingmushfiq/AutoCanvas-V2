import { CircleUser, Keyboard, LogOut, Monitor, Moon, Settings, Sun } from 'lucide-react'
import { DropdownMenu } from 'radix-ui'
import { useTranslation } from 'react-i18next'
import { useNavigate } from 'react-router'
import { useTheme } from '../../app/theme/useTheme.ts'
import { useToast } from '../../components/ui/Toast.tsx'
import { useSignedInUser, useSignOut } from '../auth/session.ts'

const itemClass =
  'flex h-8 cursor-default items-center gap-2.5 rounded-md px-2.5 text-[13px] text-fg outline-none select-none data-highlighted:bg-surface-muted'

const themeOptions = [
  { value: 'light', icon: Sun },
  { value: 'dark', icon: Moon },
  { value: 'system', icon: Monitor },
] as const

/** Who is signed in, plus personal settings: theme, keyboard shortcuts, settings, sign out. */
export function AccountMenu({ onOpenShortcuts }: { onOpenShortcuts?: () => void }) {
  const { t } = useTranslation()
  const navigate = useNavigate()
  const user = useSignedInUser()
  const signOut = useSignOut()
  const { notify } = useToast()
  const { preference, setPreference } = useTheme()

  return (
    <DropdownMenu.Root>
      <DropdownMenu.Trigger
        aria-label={t('topBar.account')}
        className="inline-flex size-8 items-center justify-center rounded-control text-fg-muted hover:bg-surface-muted hover:text-fg"
      >
        <CircleUser aria-hidden className="size-[18px]" />
      </DropdownMenu.Trigger>
      <DropdownMenu.Portal>
        <DropdownMenu.Content
          align="end"
          sideOffset={6}
          className="z-50 w-64 rounded-control border border-border bg-surface-raised p-1 shadow-float"
        >
          <div className="px-2.5 py-2">
            <p className="truncate text-sm font-medium text-fg">{user.name}</p>
            <p className="truncate text-xs text-fg-muted">{user.email}</p>
          </div>
          <DropdownMenu.Separator className="my-1 h-px bg-border" />
          <DropdownMenu.Label className="px-2.5 pt-1.5 pb-1 text-xs font-medium text-fg-subtle">
            {t('theme.label')}
          </DropdownMenu.Label>
          <DropdownMenu.RadioGroup
            value={preference}
            onValueChange={(value) => setPreference(value as typeof preference)}
          >
            {themeOptions.map(({ value, icon: Icon }) => (
              <DropdownMenu.RadioItem key={value} value={value} className={itemClass}>
                <Icon aria-hidden className="size-4 text-fg-muted" />
                <span className="flex-1">{t(`theme.${value}`)}</span>
                <DropdownMenu.ItemIndicator className="size-1.5 rounded-full bg-accent-anchor" />
              </DropdownMenu.RadioItem>
            ))}
          </DropdownMenu.RadioGroup>
          <DropdownMenu.Separator className="my-1 h-px bg-border" />
          {onOpenShortcuts && (
            <DropdownMenu.Item className={itemClass} onSelect={onOpenShortcuts}>
              <Keyboard aria-hidden className="size-4 text-fg-muted" />
              <span className="flex-1">{t('shortcuts.title')}</span>
              <kbd className="font-mono text-[11px] text-fg-subtle">?</kbd>
            </DropdownMenu.Item>
          )}
          <DropdownMenu.Item className={itemClass} onSelect={() => void navigate('/settings')}>
            <Settings aria-hidden className="size-4 text-fg-muted" />
            {t('nav.modules.settings.label')}
          </DropdownMenu.Item>
          <DropdownMenu.Item
            className={itemClass}
            onSelect={async () => {
              try {
                await signOut()
                await navigate('/sign-in', { replace: true })
              } catch {
                notify({ title: t('account.signOutFailed'), tone: 'danger' })
              }
            }}
          >
            <LogOut aria-hidden className="size-4 text-fg-muted" />
            {t('account.signOut')}
          </DropdownMenu.Item>
        </DropdownMenu.Content>
      </DropdownMenu.Portal>
    </DropdownMenu.Root>
  )
}
