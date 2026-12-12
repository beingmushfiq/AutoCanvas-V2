import { CircleUser, LogOut, Settings } from 'lucide-react'
import { DropdownMenu } from 'radix-ui'
import { useTranslation } from 'react-i18next'
import { useNavigate } from 'react-router'
import { useToast } from '../../components/ui/Toast.tsx'
import { useSignedInUser, useSignOut } from '../auth/session.ts'

const itemClass =
  'flex h-9 cursor-default items-center gap-2.5 rounded-md px-2.5 text-sm text-fg outline-none select-none data-highlighted:bg-surface-muted'

export function AccountMenu() {
  const { t } = useTranslation()
  const navigate = useNavigate()
  const user = useSignedInUser()
  const signOut = useSignOut()
  const { notify } = useToast()

  return (
    <DropdownMenu.Root>
      <DropdownMenu.Trigger
        aria-label={t('topBar.account')}
        className="inline-flex size-10 items-center justify-center rounded-control text-fg hover:bg-surface-muted"
      >
        <CircleUser aria-hidden className="size-5" />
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
