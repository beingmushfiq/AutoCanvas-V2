import { motion } from 'motion/react'
import { ChevronDown } from 'lucide-react'
import { useState } from 'react'
import { useTranslation } from 'react-i18next'
import { NavLink, useLocation } from 'react-router'
import { studioSpring } from '../../components/motion/motionTokens.ts'
import { cn } from '../../lib/cn.ts'
import { Tooltip } from '../../components/ui/Tooltip.tsx'
import { navGroups, type NavGroupId } from '../navigation.ts'
import { isModuleVisible } from '../moduleVisibility.ts'
import { useWorkspace } from '../../features/workspaces/workspaceStore.ts'

interface SidebarNavProps {
  /** false = 72px icon rail with tooltips. */
  expanded: boolean
  onNavigate?: () => void
  /** Unique layoutId namespace so desktop sidebar and mobile sheet don't animate across portals. */
  layoutNamespace?: string
}

export function SidebarNav({
  expanded,
  onNavigate,
  layoutNamespace = 'desktop-sidebar',
}: SidebarNavProps) {
  const { t } = useTranslation()
  const { pathname } = useLocation()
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
    <nav aria-label={t('nav.label')} className="flex flex-col gap-5 px-3 py-3">
      {groups.map((group) => {
        const open = !expanded || !closedGroups.has(group.id)
        const listId = `nav-group-${layoutNamespace}-${group.id}`
        return (
          <div key={group.id} className="flex flex-col gap-0.5">
            {expanded ? (
              <button
                type="button"
                aria-expanded={open}
                aria-controls={listId}
                onClick={() => toggleGroup(group.id)}
                className="flex h-6.5 items-center justify-between rounded-md px-2.5 font-mono text-[10px] font-medium tracking-[0.09em] text-fg-muted/85 uppercase transition-colors hover:text-fg"
              >
                {t(`nav.groups.${group.id}`)}
                <ChevronDown
                  aria-hidden
                  className={cn('size-3 transition-transform duration-150', !open && '-rotate-90')}
                />
              </button>
            ) : (
              <div aria-hidden className="mx-2.5 my-1 border-t border-border/70 first:hidden" />
            )}
            <ul id={listId} hidden={!open} className="flex flex-col gap-0.5">
              {group.modules.map((module) => {
                const label = t(`nav.modules.${module.id}.label`)
                const routeActive =
                  pathname === module.path || pathname.startsWith(`${module.path}/`)
                const link = (
                  <NavLink
                    to={module.path}
                    onClick={onNavigate}
                    aria-label={expanded ? undefined : label}
                    className={({ isActive }) =>
                      cn(
                        'group relative flex h-8.5 items-center gap-2.5 rounded-control text-[13.5px] font-medium tracking-[-0.01em] transition-colors duration-150',
                        expanded ? 'px-2.5' : 'justify-center',
                        isActive
                          ? 'text-fg'
                          : 'text-fg-muted hover:bg-surface-muted/75 hover:text-fg',
                      )
                    }
                  >
                    {routeActive && (
                      <motion.span
                        layoutId={`${layoutNamespace}-active-bg`}
                        transition={studioSpring}
                        aria-hidden
                        className="absolute inset-0 rounded-control bg-surface-muted shadow-[inset_0_0_0_1px_var(--border)]"
                      />
                    )}
                    {routeActive && (
                      <motion.span
                        layoutId={`${layoutNamespace}-active-bar`}
                        transition={studioSpring}
                        aria-hidden
                        className="absolute start-0 top-1.5 bottom-1.5 w-[2.5px] rounded-full bg-accent-anchor"
                      />
                    )}
                    <module.icon
                      aria-hidden
                      className={cn(
                        'relative z-10 size-[17px] shrink-0 transition-colors',
                        routeActive ? 'text-accent' : 'text-fg-muted group-hover:text-fg',
                      )}
                    />
                    {expanded && <span className="relative z-10 truncate">{label}</span>}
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
