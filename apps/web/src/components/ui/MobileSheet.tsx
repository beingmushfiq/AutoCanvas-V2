import { Drawer } from 'vaul'
import { X } from 'lucide-react'
import type { ReactNode } from 'react'
import { useTranslation } from 'react-i18next'
import { cn } from '../../lib/cn.ts'

interface MobileSheetProps {
  open: boolean
  onOpenChange: (open: boolean) => void
  title: string
  description?: string
  children: ReactNode
  className?: string
}

/**
 * Native-feeling bottom-sheet drawer powered by Vaul for <768px mobile PWA flows.
 */
export function MobileSheet({
  open,
  onOpenChange,
  title,
  description,
  children,
  className,
}: MobileSheetProps) {
  const { t } = useTranslation()
  return (
    <Drawer.Root open={open} onOpenChange={onOpenChange}>
      <Drawer.Portal>
        <Drawer.Overlay className="fixed inset-0 z-40 bg-overlay backdrop-blur-[2px]" />
        <Drawer.Content
          className={cn(
            'safe-pb fixed inset-x-0 bottom-0 z-50 flex max-h-[88dvh] flex-col rounded-t-[20px] border-t border-border bg-surface-raised shadow-float outline-none',
            className,
          )}
        >
          <div aria-hidden className="mx-auto mt-3 mb-1 h-1 w-10 shrink-0 rounded-full bg-border" />
          <header className="flex items-center justify-between gap-3 border-b border-border px-5 py-3">
            <div className="min-w-0">
              <Drawer.Title className="truncate text-base font-semibold text-fg">
                {title}
              </Drawer.Title>
              {description && (
                <Drawer.Description className="text-xs text-fg-muted">
                  {description}
                </Drawer.Description>
              )}
            </div>
            <Drawer.Close
              aria-label={t('common.close')}
              className="inline-flex size-8 shrink-0 items-center justify-center rounded-control text-fg-muted transition-colors hover:bg-surface-muted hover:text-fg"
            >
              <X aria-hidden className="size-4" />
            </Drawer.Close>
          </header>
          <div className="min-h-0 flex-1 overflow-y-auto px-4 py-3">{children}</div>
        </Drawer.Content>
      </Drawer.Portal>
    </Drawer.Root>
  )
}
