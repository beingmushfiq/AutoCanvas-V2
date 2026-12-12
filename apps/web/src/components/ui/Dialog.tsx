import { Dialog as RadixDialog } from 'radix-ui'
import { X } from 'lucide-react'
import type { ReactNode } from 'react'
import { useTranslation } from 'react-i18next'
import { cn } from '../../lib/cn.ts'

interface DialogProps {
  open?: boolean
  onOpenChange?: (open: boolean) => void
  trigger?: ReactNode
  title: string
  description?: string
  children?: ReactNode
  footer?: ReactNode
  /** Drawer variant slides in from the inline-end edge (or start, for navigation). */
  variant?: 'dialog' | 'drawer-end' | 'drawer-start'
  className?: string
}

const layouts = {
  dialog:
    'top-1/2 left-1/2 w-[min(32rem,calc(100vw-2rem))] -translate-x-1/2 -translate-y-1/2 rounded-dialog',
  'drawer-end': 'inset-y-0 end-0 w-[min(22rem,100vw)] border-s border-border',
  'drawer-start': 'inset-y-0 start-0 w-[min(18rem,85vw)] border-e border-border',
} as const

/**
 * Modal dialog and drawer. Radix handles focus trapping, Escape, scroll lock and focus
 * restoration to the trigger.
 */
export function Dialog({
  open,
  onOpenChange,
  trigger,
  title,
  description,
  children,
  footer,
  variant = 'dialog',
  className,
}: DialogProps) {
  const { t } = useTranslation()
  return (
    <RadixDialog.Root open={open} onOpenChange={onOpenChange}>
      {trigger && <RadixDialog.Trigger asChild>{trigger}</RadixDialog.Trigger>}
      <RadixDialog.Portal>
        <RadixDialog.Overlay className="fixed inset-0 z-40 bg-overlay" />
        <RadixDialog.Content
          className={cn(
            'fixed z-50 flex flex-col bg-surface-raised text-fg shadow-float',
            layouts[variant],
            className,
          )}
          {...(description ? {} : { 'aria-describedby': undefined })}
        >
          <div className="flex flex-col gap-1 p-5 pe-14 pb-3">
            <RadixDialog.Title className="text-base font-semibold">{title}</RadixDialog.Title>
            {description && (
              <RadixDialog.Description className="text-sm text-fg-muted">
                {description}
              </RadixDialog.Description>
            )}
          </div>
          <div className="min-h-0 flex-1 overflow-y-auto px-5 pb-5">{children}</div>
          {footer && (
            <div className="flex justify-end gap-2 border-t border-border px-5 py-3">{footer}</div>
          )}
          {/* Last in DOM order so opening the dialog focuses the first field, not Close;
              still reachable by Tab and Escape, and shown top-right. */}
          <RadixDialog.Close
            aria-label={t('common.close')}
            className="absolute end-4 top-4 inline-flex size-8 items-center justify-center rounded-control text-fg-muted hover:bg-surface-muted"
          >
            <X aria-hidden className="size-4" />
          </RadixDialog.Close>
        </RadixDialog.Content>
      </RadixDialog.Portal>
    </RadixDialog.Root>
  )
}
