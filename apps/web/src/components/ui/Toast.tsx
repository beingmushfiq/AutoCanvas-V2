import { Toast as RadixToast } from 'radix-ui'
import { X } from 'lucide-react'
import { createContext, useCallback, useContext, useMemo, useState, type ReactNode } from 'react'
import { useTranslation } from 'react-i18next'
import { cn } from '../../lib/cn.ts'

interface ToastMessage {
  id: number
  title: string
  description?: string
  tone?: 'neutral' | 'success' | 'danger'
}

interface ToastContextValue {
  notify: (toast: Omit<ToastMessage, 'id'>) => void
}

const ToastContext = createContext<ToastContextValue | null>(null)

/**
 * Transient confirmations. Important workflow events must also be recorded in persistent
 * notifications/activity (Design.md §5), not only toasts.
 */
export function ToastProvider({ children }: { children: ReactNode }) {
  const { t } = useTranslation()
  const [toasts, setToasts] = useState<ToastMessage[]>([])

  const notify = useCallback((toast: Omit<ToastMessage, 'id'>) => {
    setToasts((current) => [...current, { ...toast, id: Date.now() + Math.random() }])
  }, [])

  const value = useMemo(() => ({ notify }), [notify])

  return (
    <ToastContext.Provider value={value}>
      <RadixToast.Provider swipeDirection="right" label={t('app.name')}>
        {children}
        {toasts.map((toast) => (
          <RadixToast.Root
            key={toast.id}
            onOpenChange={(open) => {
              if (!open) setToasts((current) => current.filter((item) => item.id !== toast.id))
            }}
            className={cn(
              'flex items-start gap-3 rounded-card border border-border bg-surface-raised p-4 shadow-float',
              toast.tone === 'danger' && 'border-danger',
            )}
          >
            <div className="flex flex-1 flex-col gap-0.5">
              <RadixToast.Title className="text-sm font-semibold text-fg">
                {toast.title}
              </RadixToast.Title>
              {toast.description && (
                <RadixToast.Description className="text-sm text-fg-muted">
                  {toast.description}
                </RadixToast.Description>
              )}
            </div>
            <RadixToast.Close
              aria-label={t('common.dismiss')}
              className="inline-flex size-7 items-center justify-center rounded-md text-fg-muted hover:bg-surface-muted"
            >
              <X aria-hidden className="size-4" />
            </RadixToast.Close>
          </RadixToast.Root>
        ))}
        <RadixToast.Viewport className="fixed end-4 bottom-4 z-50 flex w-[min(24rem,calc(100vw-2rem))] flex-col gap-2 outline-none" />
      </RadixToast.Provider>
    </ToastContext.Provider>
  )
}

// eslint-disable-next-line react/only-export-components
export function useToast(): ToastContextValue {
  const value = useContext(ToastContext)
  if (!value) throw new Error('useToast must be used inside <ToastProvider>')
  return value
}
