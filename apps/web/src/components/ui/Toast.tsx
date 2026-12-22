import { createContext, useCallback, useContext, useMemo, type ReactNode } from 'react'
import { useTranslation } from 'react-i18next'
import { Toaster, toast as sonnerToast } from 'sonner'
import { useTheme } from '../../app/theme/useTheme.ts'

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
 * Editorial Studio toast system powered by Sonner.
 * Keeps the existing ToastProvider / useToast API while delivering spring-stacked notifications.
 */
export function ToastProvider({ children }: { children: ReactNode }) {
  const { t } = useTranslation()
  const { resolved } = useTheme()

  const notify = useCallback((message: Omit<ToastMessage, 'id'>) => {
    const opts = { description: message.description }
    if (message.tone === 'success') {
      sonnerToast.success(message.title, opts)
    } else if (message.tone === 'danger') {
      sonnerToast.error(message.title, opts)
    } else {
      sonnerToast(message.title, opts)
    }
  }, [])

  const value = useMemo(() => ({ notify }), [notify])

  return (
    <ToastContext.Provider value={value}>
      {children}
      <Toaster
        theme={resolved}
        position="bottom-right"
        closeButton
        toastOptions={{
          closeButtonAriaLabel: t('common.dismiss'),
          classNames: {
            toast:
              'rounded-card border border-border bg-surface-raised text-fg shadow-float font-sans',
            title: 'text-sm font-semibold text-fg',
            description: 'text-xs text-fg-muted',
            actionButton:
              'rounded-control bg-ink-btn text-ink-btn-fg text-xs font-medium px-3 py-1.5',
            closeButton: 'border border-border bg-surface text-fg-muted hover:text-fg',
          },
        }}
      />
    </ToastContext.Provider>
  )
}

// eslint-disable-next-line react/only-export-components
export function useToast(): ToastContextValue {
  const value = useContext(ToastContext)
  if (!value) throw new Error('useToast must be used inside <ToastProvider>')
  return value
}
