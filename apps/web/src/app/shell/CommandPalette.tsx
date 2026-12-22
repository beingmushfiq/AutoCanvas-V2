import { Command } from 'cmdk'
import { Monitor, Moon, Plus, Search, Sun } from 'lucide-react'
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
  'flex h-10 cursor-default items-center gap-3 rounded-control px-3 text-sm text-fg transition-colors data-[selected=true]:bg-surface-muted data-[selected=true]:text-fg'
const groupClass =
  '[&_[cmdk-group-heading]]:px-3 [&_[cmdk-group-heading]]:py-1.5 [&_[cmdk-group-heading]]:font-mono [&_[cmdk-group-heading]]:text-[10px] [&_[cmdk-group-heading]]:font-medium [&_[cmdk-group-heading]]:tracking-[0.08em] [&_[cmdk-group-heading]]:text-fg-muted [&_[cmdk-group-heading]]:uppercase'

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
      overlayClassName="fixed inset-0 z-40 bg-overlay backdrop-blur-[3px]"
      contentClassName="fixed top-[12vh] left-1/2 z-50 w-[min(38rem,calc(100vw-2rem))] -translate-x-1/2 overflow-hidden rounded-dialog border border-border bg-surface-raised shadow-float"
    >
      <div className="flex items-center gap-2.5 border-b border-border px-4">
        <Search aria-hidden className="size-4 shrink-0 text-accent" />
        <Command.Input
          placeholder={t('commandPalette.placeholder')}
          className="h-12 w-full bg-transparent text-sm text-fg outline-none placeholder:text-fg-muted"
        />
        <kbd className="rounded border border-border bg-surface-muted px-1.5 py-0.5 font-mono text-[10px] text-fg-muted">
          Esc
        </kbd>
      </div>
      <Command.List className="max-h-[min(25rem,60vh)] overflow-y-auto p-2">
        <Command.Empty className="px-3 py-8 text-center text-sm text-fg-muted">
          {t('commandPalette.empty')}
        </Command.Empty>
        {can('content.create') && (
          <Command.Group heading={t('home.quickActions')} className={groupClass}>
            <Command.Item
              value={t('shortcuts.items.newContent')}
              keywords={['new', 'create', 'post', 'compose']}
              onSelect={() => run(() => navigate('/content/new'))}
              className={itemClass}
            >
              <Plus aria-hidden className="size-4 text-accent" />
              <span className="flex-1">{t('shortcuts.items.newContent')}</span>
              <span className="font-mono text-[11px] text-fg-muted">/content/new</span>
            </Command.Item>
          </Command.Group>
        )}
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
                  <span className="flex-1">{label}</span>
                  <span className="font-mono text-[11px] text-fg-muted/75">{module.path}</span>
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
