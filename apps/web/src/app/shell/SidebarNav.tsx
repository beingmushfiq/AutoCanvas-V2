import { ChevronDown } from 'lucide-react'
import { useState } from 'react'
import { useTranslation } from 'react-i18next'
import { NavLink, useLocation } from 'react-router'
import { cn } from '../../lib/cn.ts'
import { Tooltip } from '../../components/ui/Tooltip.tsx'
import { navGroups, type NavGroupId } from '../navigation.ts'
import { isModuleVisible } from '../moduleVisibility.ts'
import { useWorkspace } from '../../features/workspaces/workspaceStore.ts'

interface SidebarNavProps {
  /** false = 72px icon rail with tooltips. */
  expanded: boolean
  onNavigate?: () => void
  /** Unique id namespace so the desktop sidebar and the mobile sheet don't share element ids. */
  layoutNamespace?: string
  /** Only these groups (the desktop sidebar pins the workspace group to its foot). */
  groupIds?: NavGroupId[]
  /** Group headings; off for the pinned foot, whose items need no label. */
  showGroupLabels?: boolean
}

export function SidebarNav({
  expanded,
  onNavigate,
  layoutNamespace = 'desktop-sidebar',
  groupIds,
  showGroupLabels = true,
}: SidebarNavProps) {
  const { t } = useTranslation()
  const { pathname } = useLocation()
  const [closedGroups, setClosedGroups] = useState<Set<NavGroupId>>(new Set())
  const { active, can } = useWorkspace()
  const groups = navGroups
    .filter((group) => !groupIds || groupIds.includes(group.id))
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
    <nav
      aria-label={showGroupLabels ? t('nav.label') : t('nav.workspaceLabel')}
      className={cn('flex flex-col px-2.5', showGroupLabels ? 'gap-4 py-3' : 'gap-1 py-2')}
    >
      {groups.map((group) => {
        const open = !expanded || !closedGroups.has(group.id)
        const listId = `nav-group-${layoutNamespace}-${group.id}`
        return (
          <div key={group.id} className="flex flex-col gap-0.5">
            {!showGroupLabels ? null : expanded ? (
              <button
                type="button"
                aria-expanded={open}
                aria-controls={listId}
                onClick={() => toggleGroup(group.id)}
                className="group/label flex h-6 items-center justify-between rounded-md px-2 text-xs font-medium text-fg-subtle transition-colors hover:text-fg"
              >
                {t(`nav.groups.${group.id}`)}
                <ChevronDown
                  aria-hidden
                  className={cn(
                    'size-3 opacity-0 transition duration-150 group-hover/label:opacity-100 group-focus-visible/label:opacity-100',
                    !open && '-rotate-90 opacity-100',
                  )}
                />
              </button>
            ) : (
              <div aria-hidden className="mx-2 my-1 border-t border-border first:hidden" />
            )}
            <ul id={listId} hidden={!open} className="flex flex-col gap-0.5">
              {group.modules.map((module) => {
                const label = t(`nav.modules.${module.id}.label`)
                const routeActive =
                  pathname === module.path || pathname.startsWith(`${module.path}/`)
                const link = (
                  <NavLink
                    to={module.path}
                    data-tour={module.id}
                    onClick={onNavigate}
                    aria-label={expanded ? undefined : label}
                    className={cn(
                      'group relative flex h-8 items-center gap-2.5 rounded-control text-[13px] font-medium transition-colors duration-150',
                      expanded ? 'px-2' : 'justify-center',
                      routeActive
                        ? 'bg-surface-muted text-fg'
                        : 'text-fg-muted hover:bg-surface-muted hover:text-fg',
                    )}
                  >
                    {routeActive && (
                      <span
                        aria-hidden
                        className="absolute start-0 top-2 bottom-2 w-0.5 rounded-full bg-accent-anchor"
                      />
                    )}
                    <module.icon
                      aria-hidden
                      className={cn(
                        'size-4 shrink-0 transition-colors',
                        routeActive ? 'text-fg' : 'text-fg-subtle group-hover:text-fg',
                      )}
                    />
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
