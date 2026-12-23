import type { ReactNode } from 'react'
import { cn } from '../../lib/cn.ts'

/**
 * The one row above any list (DESIGN_CONTRACT §4): search and filters on the left, view switches and
 * the primary action on the right. Wraps to a second row only on narrow screens.
 */
export function Toolbar({
  children,
  end,
  className,
  label,
}: {
  /** Search field and filter menus. */
  children?: ReactNode
  /** View switch, secondary actions and the primary action. */
  end?: ReactNode
  className?: string
  /** Accessible name for the toolbar region, e.g. "Filter posts". */
  label?: string
}) {
  return (
    <div
      role="toolbar"
      aria-label={label}
      className={cn('mb-4 flex flex-wrap items-center gap-2', className)}
    >
      <div className="flex min-w-0 flex-1 flex-wrap items-center gap-2">{children}</div>
      {end && <div className="flex flex-wrap items-center gap-2">{end}</div>}
    </div>
  )
}
