import { Building2, Check, ChevronDown, Plus, User } from 'lucide-react'
import { DropdownMenu } from 'radix-ui'
import { useState } from 'react'
import { useTranslation } from 'react-i18next'
import { translateOr } from '../../i18n/dynamic.ts'
import { cn } from '../../lib/cn.ts'
import { useSignedInUser } from '../auth/session.ts'
import { CreateWorkspaceDialog } from './CreateWorkspaceDialog.tsx'
import { useWorkspace } from './workspaceStore.ts'

const itemClass =
  'flex h-9 cursor-default items-center gap-2.5 rounded-md px-2.5 text-sm text-fg outline-none select-none data-disabled:opacity-50 data-highlighted:bg-surface-muted'

/** Shows the active workspace and switches between the caller's workspaces (Design.md §3). */
export function WorkspaceSwitcher() {
  const { t } = useTranslation()
  const user = useSignedInUser()
  const { workspaces, active, setActive } = useWorkspace()
  const [creating, setCreating] = useState(false)

  return (
    <>
      <DropdownMenu.Root>
        <DropdownMenu.Trigger
          aria-label={t('workspaces.switcherLabel', { name: active.name })}
          title={active.name}
          className="inline-flex h-8 max-w-64 items-center gap-1.5 rounded-control px-2 text-[13px] font-medium text-fg hover:bg-surface-muted"
        >
          {active.type === 'personal' ? (
            <User aria-hidden className="size-4 shrink-0 text-fg-muted" />
          ) : (
            <Building2 aria-hidden className="size-4 shrink-0 text-fg-muted" />
          )}
          <span className="truncate">{active.name}</span>
          <ChevronDown aria-hidden className="size-3.5 shrink-0 text-fg-subtle" />
        </DropdownMenu.Trigger>
        <DropdownMenu.Portal>
          <DropdownMenu.Content
            align="start"
            sideOffset={6}
            className="z-50 w-72 rounded-control border border-border bg-surface-raised p-1 shadow-float"
          >
            <DropdownMenu.Label className="px-2.5 py-1.5 text-xs font-medium text-fg-muted">
              {t('workspaces.yourWorkspaces')}
            </DropdownMenu.Label>
            <DropdownMenu.RadioGroup value={active.id} onValueChange={setActive}>
              {workspaces.map((workspace) => (
                <DropdownMenu.RadioItem
                  key={workspace.id}
                  value={workspace.id}
                  className={itemClass}
                >
                  {workspace.type === 'personal' ? (
                    <User aria-hidden className="size-4 text-fg-muted" />
                  ) : (
                    <Building2 aria-hidden className="size-4 text-fg-muted" />
                  )}
                  <span className="min-w-0 flex-1">
                    <span className="block truncate">{workspace.name}</span>
                    <span className="block truncate text-xs text-fg-muted">
                      {t(`workspaces.type.${workspace.type}`)} ·{' '}
                      {workspace.membership.role_keys
                        .map((key) => translateOr(`roles.${key}`, key))
                        .join(', ')}
                    </span>
                  </span>
                  <DropdownMenu.ItemIndicator>
                    <Check aria-hidden className="size-4 text-accent" />
                  </DropdownMenu.ItemIndicator>
                </DropdownMenu.RadioItem>
              ))}
            </DropdownMenu.RadioGroup>
            <DropdownMenu.Separator className="my-1 h-px bg-border" />
            <DropdownMenu.Item
              className={cn(itemClass)}
              disabled={!user.email_verified}
              onSelect={() => setCreating(true)}
            >
              <Plus aria-hidden className="size-4 text-fg-muted" />
              <span className="flex-1">{t('workspaces.create.menu')}</span>
            </DropdownMenu.Item>
            {!user.email_verified && (
              <p className="px-2.5 pb-1.5 text-xs text-fg-muted">
                {t('workspaces.create.verifyFirst')}
              </p>
            )}
          </DropdownMenu.Content>
        </DropdownMenu.Portal>
      </DropdownMenu.Root>
      <CreateWorkspaceDialog open={creating} onOpenChange={setCreating} />
    </>
  )
}
