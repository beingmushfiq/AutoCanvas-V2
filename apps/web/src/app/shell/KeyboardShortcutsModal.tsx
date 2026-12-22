import { useEffect } from 'react'
import { useTranslation } from 'react-i18next'
import { Dialog } from '../../components/ui/Dialog.tsx'

interface KeyboardShortcutsModalProps {
  open: boolean
  onOpenChange: (open: boolean) => void
}

function KeyCap({ children }: { children: string }) {
  return (
    <kbd className="inline-flex min-w-6 items-center justify-center rounded-md border border-border bg-surface-muted px-1.5 py-0.5 font-mono text-[11px] font-medium text-fg shadow-[0_1px_0_var(--border)]">
      {children}
    </kbd>
  )
}

/**
 * Global `?` keyboard shortcuts reference modal with crisp Geist Mono keycaps.
 */
export function KeyboardShortcutsModal({ open, onOpenChange }: KeyboardShortcutsModalProps) {
  const { t } = useTranslation()
  const isMac = typeof navigator !== 'undefined' && /mac/i.test(navigator.platform)
  const mod = isMac ? '⌘' : 'Ctrl'

  useEffect(() => {
    const onKeyDown = (event: KeyboardEvent) => {
      if (event.metaKey || event.ctrlKey || event.altKey) return
      const target = event.target as HTMLElement | null
      const tag = target?.tagName?.toLowerCase()
      if (tag === 'input' || tag === 'textarea' || tag === 'select' || target?.isContentEditable) {
        return
      }
      if (event.key === '?') {
        event.preventDefault()
        onOpenChange(!open)
      }
    }
    window.addEventListener('keydown', onKeyDown)
    return () => window.removeEventListener('keydown', onKeyDown)
  }, [open, onOpenChange])

  const groups = [
    {
      heading: t('shortcuts.groups.navigation'),
      rows: [
        { label: t('shortcuts.items.commandPalette'), keys: [mod, 'K'] },
        { label: t('shortcuts.items.shortcutsModal'), keys: ['?'] },
        { label: t('shortcuts.items.closeDialog'), keys: ['Esc'] },
      ],
    },
    {
      heading: t('shortcuts.groups.workspace'),
      rows: [{ label: t('shortcuts.items.newContent'), keys: ['/content/new'] }],
    },
  ]

  return (
    <Dialog
      open={open}
      onOpenChange={onOpenChange}
      title={t('shortcuts.title')}
      description={t('shortcuts.description')}
      className="max-w-md"
    >
      <div className="flex flex-col gap-5">
        {groups.map((group) => (
          <div key={group.heading} className="flex flex-col gap-2">
            <h3 className="text-xs font-medium tracking-wide text-fg-muted uppercase">
              {group.heading}
            </h3>
            <ul className="divide-y divide-border/70 rounded-control border border-border bg-surface">
              {group.rows.map((row) => (
                <li
                  key={row.label}
                  className="flex items-center justify-between gap-4 px-3.5 py-2.5 text-sm"
                >
                  <span className="text-fg">{row.label}</span>
                  <span className="flex shrink-0 items-center gap-1">
                    {row.keys.map((k) => (
                      <KeyCap key={k}>{k}</KeyCap>
                    ))}
                  </span>
                </li>
              ))}
            </ul>
          </div>
        ))}
      </div>
    </Dialog>
  )
}
