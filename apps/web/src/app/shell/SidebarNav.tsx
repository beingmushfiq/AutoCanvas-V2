import { ChevronDown } from 'lucide-react'
import { useState } from 'react'
import { useTranslation } from 'react-i18next'
import { NavLink } from 'react-router'
import { cn } from '../../lib/cn.ts'
import { Tooltip } from '../../components/ui/Tooltip.tsx'
import { navGroups, type NavGroupId } from '../navigation.ts'
import { isModuleVisible } from '../moduleVisibility.ts'
import { useWorkspace } from '../../features/workspaces/workspaceStore.ts'

interface SidebarNavProps {
  /** false = 72px icon rail with tooltips. */
  expanded: boolean
  onNavigate?: () => void
}

export function SidebarNav({ expanded, onNavigate }: SidebarNavProps) {
  const { t } = useTranslation()
  const [closedGroups, setClosedGroups] = useState<Set<NavGroupId>>(new Set())
  const { active, can } = useWorkspace()
  const groups = navGroups
    .map((group) => ({
      ...group,
      modules: group.modules.filter((m) => isModuleVisible(m, active, can)),
    }))
    .filter((group) => group.modules.length > 0)

  const toggleGroup = (id: NavGroupId) =>
    setClosedGroups((current) => {
      const next = new Set(current)
      if (next.has(id)) next.delete(id)
      else next.add(id)
      return next
    })

  return (
    <nav aria-label={t('nav.label')} className="flex flex-col gap-4 px-3 py-2">
      {groups.map((group) => {
        const open = !expanded || !closedGroups.has(group.id)
        const listId = `nav-group-${group.id}`
        return (
          <div key={group.id} className="flex flex-col gap-0.5">
            {expanded ? (
              <button
                type="button"
                aria-expanded={open}
                aria-controls={listId}
                onClick={() => toggleGroup(group.id)}
                className="flex h-7 items-center justify-between rounded-md px-2 text-xs font-medium text-fg-muted hover:text-fg"
              >
                {t(`nav.groups.${group.id}`)}
                <ChevronDown
                  aria-hidden
                  className={cn(
                    'size-3.5 transition-transform duration-150',
                    !open && '-rotate-90',
                  )}
                />
              </button>
            ) : (
              <div aria-hidden className="mx-2 my-1 border-t border-border first:hidden" />
            )}
            <ul id={listId} hidden={!open} className="flex flex-col gap-0.5">
              {group.modules.map((module) => {
                const label = t(`nav.modules.${module.id}.label`)
                const link = (
                  <NavLink
                    to={module.path}
                    onClick={onNavigate}
                    aria-label={expanded ? undefined : label}
                    className={({ isActive }) =>
                      cn(
                        'flex h-9 items-center gap-3 rounded-control text-sm font-medium transition-colors duration-150',
                        expanded ? 'px-2.5' : 'justify-center',
                        isActive
                          ? 'bg-accent/12 text-accent'
                          : 'text-fg-muted hover:bg-surface-muted hover:text-fg',
                      )
                    }
                  >
                    <module.icon aria-hidden className="size-[18px] shrink-0" />
                    {expanded && <span className="truncate">{label}</span>}
                  </NavLink>
                )
                return (
                  <li key={module.id}>
                    {expanded ? (
                      link
                    ) : (
                      <Tooltip content={label} side="right">
                        {link}
                      </Tooltip>
                    )}
                  </li>
                )
              })}
            </ul>
          </div>
        )
      })}
    </nav>
  )
}
