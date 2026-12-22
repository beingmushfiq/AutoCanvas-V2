import { useEffect, useRef } from 'react'
import { useTranslation } from 'react-i18next'
import { toast } from 'sonner'

interface BeforeInstallPromptEvent extends Event {
  prompt: () => Promise<void>
  userChoice: Promise<{ outcome: 'accepted' | 'dismissed' }>
}

const INSTALL_DISMISSED_KEY = 'autocanvas.pwa.install-dismissed'

/**
 * Subtle PWA install & service-worker update prompt surfaced through Sonner.
 * Gracefully no-ops in test environments where virtual SW registration is absent.
 */
export function PwaStatusPrompt() {
  const { t } = useTranslation()
  const promptedRef = useRef(false)

  useEffect(() => {
    if (typeof window === 'undefined') return

    const onBeforeInstall = (event: Event) => {
      event.preventDefault()
      if (promptedRef.current) return
      try {
        if (window.sessionStorage.getItem(INSTALL_DISMISSED_KEY) === '1') return
      } catch {
        // Ignore storage errors in private browsing.
      }
      promptedRef.current = true
      const installEvent = event as BeforeInstallPromptEvent

      toast(t('pwa.installTitle'), {
        description: t('pwa.installDescription'),
        duration: 12_000,
        action: {
          label: t('pwa.install'),
          onClick: () => {
            void installEvent.prompt()
          },
        },
        onDismiss: () => {
          try {
            window.sessionStorage.setItem(INSTALL_DISMISSED_KEY, '1')
          } catch {
            // Ignore storage errors.
          }
        },
      })
    }

    window.addEventListener('beforeinstallprompt', onBeforeInstall)
    return () => window.removeEventListener('beforeinstallprompt', onBeforeInstall)
  }, [t])

  return null
}
