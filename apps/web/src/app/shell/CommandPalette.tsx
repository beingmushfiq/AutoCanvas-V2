import { Command } from 'cmdk'
import { Monitor, Moon, Sun } from 'lucide-react'
import { useEffect } from 'react'
import { useTranslation } from 'react-i18next'
import { useNavigate } from 'react-router'
import { allModules } from '../navigation.ts'
import { isModuleVisible } from '../moduleVisibility.ts'
import { useWorkspace } from '../../features/workspaces/workspaceStore.ts'
import { useTheme } from '../theme/useTheme.ts'

interface CommandPaletteProps {
  open: boolean
  onOpenChange: (open: boolean) => void
}

const itemClass =
  'flex h-10 cursor-default items-center gap-3 rounded-control px-3 text-sm text-fg data-[selected=true]:bg-surface-muted'
const groupClass =
  '[&_[cmdk-group-heading]]:px-3 [&_[cmdk-group-heading]]:py-1.5 [&_[cmdk-group-heading]]:text-xs [&_[cmdk-group-heading]]:font-medium [&_[cmdk-group-heading]]:text-fg-muted'

/** Global Ctrl/Cmd+K palette: jump to any module or run a command. */
export function CommandPalette({ open, onOpenChange }: CommandPaletteProps) {
  const { t } = useTranslation()
  const { active, can } = useWorkspace()
  const navigate = useNavigate()
  const { setPreference } = useTheme()

  useEffect(() => {
    const onKeyDown = (event: KeyboardEvent) => {
      if (event.key.toLowerCase() === 'k' && (event.metaKey || event.ctrlKey)) {
        event.preventDefault()
        onOpenChange(!open)
      }
    }
    window.addEventListener('keydown', onKeyDown)
    return () => window.removeEventListener('keydown', onKeyDown)
  }, [open, onOpenChange])

  const run = (action: () => void) => {
    action()
    onOpenChange(false)
  }

  return (
    <Command.Dialog
      open={open}
      onOpenChange={onOpenChange}
      label={t('commandPalette.title')}
      overlayClassName="fixed inset-0 z-40 bg-overlay"
      contentClassName="fixed top-[12vh] left-1/2 z-50 w-[min(36rem,calc(100vw-2rem))] -translate-x-1/2 overflow-hidden rounded-dialog border border-border bg-surface-raised shadow-float"
    >
      <Command.Input
        placeholder={t('commandPalette.placeholder')}
        className="h-12 w-full border-b border-border bg-transparent px-4 text-sm text-fg outline-none placeholder:text-fg-muted"
      />
      <Command.List className="max-h-[min(24rem,60vh)] overflow-y-auto p-2">
        <Command.Empty className="px-3 py-6 text-center text-sm text-fg-muted">
          {t('commandPalette.empty')}
        </Command.Empty>
        <Command.Group heading={t('commandPalette.navigate')} className={groupClass}>
          {allModules
            .filter((m) => isModuleVisible(m, active, can))
            .map((module) => {
              const label = t(`nav.modules.${module.id}.label`)
              return (
                <Command.Item
                  key={module.id}
                  value={label}
                  keywords={[module.id, module.path]}
                  onSelect={() => run(() => navigate(module.path))}
                  className={itemClass}
                >
                  <module.icon aria-hidden className="size-4 text-fg-muted" />
                  {label}
                </Command.Item>
              )
            })}
        </Command.Group>
        <Command.Group heading={t('commandPalette.commands')} className={groupClass}>
          {(
            [
              ['system', Monitor],
              ['light', Sun],
              ['dark', Moon],
            ] as const
          ).map(([value, Icon]) => {
            const label = t('theme.switchTo', { name: t(`theme.${value}`) })
            return (
              <Command.Item
                key={value}
                value={label}
                onSelect={() => run(() => setPreference(value))}
                className={itemClass}
              >
                <Icon aria-hidden className="size-4 text-fg-muted" />
                {label}
              </Command.Item>
            )
          })}
        </Command.Group>
      </Command.List>
    </Command.Dialog>
  )
}
