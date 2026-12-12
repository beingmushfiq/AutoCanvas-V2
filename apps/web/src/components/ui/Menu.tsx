import { DropdownMenu } from 'radix-ui'
import type { ReactNode } from 'react'
import { cn } from '../../lib/cn.ts'

interface MenuProps {
  trigger: ReactNode
  label: string
  items: { id: string; label: string; onSelect: () => void; danger?: boolean; disabled?: boolean }[]
}

export function Menu({ trigger, label, items }: MenuProps) {
  return (
    <DropdownMenu.Root>
      <DropdownMenu.Trigger asChild>{trigger}</DropdownMenu.Trigger>
      <DropdownMenu.Portal>
        <DropdownMenu.Content
          aria-label={label}
          align="end"
          sideOffset={6}
          className="z-50 min-w-44 rounded-control border border-border bg-surface-raised p-1 shadow-float"
        >
          {items.map((item) => (
            <DropdownMenu.Item
              key={item.id}
              disabled={item.disabled}
              onSelect={item.onSelect}
              className={cn(
                'flex h-9 cursor-default items-center rounded-md px-3 text-sm outline-none select-none data-disabled:opacity-50 data-highlighted:bg-surface-muted',
                item.danger ? 'text-danger' : 'text-fg',
              )}
            >
              {item.label}
            </DropdownMenu.Item>
          ))}
        </DropdownMenu.Content>
      </DropdownMenu.Portal>
    </DropdownMenu.Root>
  )
}
